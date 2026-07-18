<?php

use App\Enums\SessionStatus;
use App\Enums\TableStatus;
use App\Events\BillRequested;
use App\Http\Middleware\ResolveGuestSession;
use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function billableGuestSession(): TableSession
{
    $restaurant = Restaurant::factory()->create(['service_charge_pct' => 0]);
    $table = Table::factory()
        ->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())
        ->create(['status' => TableStatus::Occupied]);

    return TableSession::factory()->forTable($table)->withToken('tok')->create();
}

function guestPost(string $route)
{
    return test()
        ->withCredentials()
        ->withUnencryptedCookie(ResolveGuestSession::COOKIE, 'tok')
        ->postJson(route($route));
}

it('lets a guest request the bill, freezing the tab and notifying reception', function () {
    Event::fake([BillRequested::class]);
    $session = billableGuestSession();

    guestPost('guest.api.bill')->assertOk()->assertJson(['status' => 'bill_requested']);

    expect($session->fresh()->status)->toBe(SessionStatus::BillRequested)
        ->and($session->table->fresh()->status)->toBe(TableStatus::BillRequested);

    Event::assertDispatched(BillRequested::class); // reception board listens on this
});

it('does not double-ring reception when a guest taps request twice', function () {
    Event::fake([BillRequested::class]);
    billableGuestSession();

    guestPost('guest.api.bill')->assertOk();
    guestPost('guest.api.bill')->assertOk();

    Event::assertDispatchedTimes(BillRequested::class, 1);
});

it('returns 503 for a payment intent when online payment is not configured', function () {
    config()->set('services.razorpay.key', null);
    billableGuestSession();

    guestPost('guest.api.payment.intent')->assertStatus(503);
});

it('opens a payment intent: requests the bill, generates the invoice and a gateway order', function () {
    config()->set('services.razorpay.key', 'rzp_test_key');
    config()->set('services.razorpay.secret', 'secret');
    Http::fake(['api.razorpay.com/v1/orders' => Http::response(['id' => 'order_GUEST'], 200)]);

    $session = billableGuestSession();

    $response = guestPost('guest.api.payment.intent')->assertOk();

    $response->assertJson([
        'key' => 'rzp_test_key',
        'order_id' => 'order_GUEST',
    ]);

    expect($session->fresh()->status)->toBe(SessionStatus::BillRequested);
});
