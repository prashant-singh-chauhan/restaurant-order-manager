<?php

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\LoyaltyAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\Review;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use App\Services\GuestPrivacyService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

/**
 * @return array{0: Restaurant, 1: TableSession, 2: Invoice}
 */
function guestWithData(string $phone = '9800000009'): array
{
    $restaurant = Restaurant::factory()->create();
    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create();
    $session = TableSession::factory()->forTable($table)->create(['guest_phone' => $phone]);

    $order = Order::factory()->forSession($session)->create();
    OrderItem::factory()->forOrder($order)->create(['item_name_snapshot' => 'Biryani']);
    Review::factory()->forSession($session)->create(['rating' => 5, 'comment' => 'Loved it', 'photos' => ['a.jpg']]);
    $invoice = Invoice::factory()->forSession($session)->create(['status' => InvoiceStatus::Paid, 'total' => '400.00']);
    LoyaltyAccount::factory()->forRestaurant($restaurant)->create(['phone' => $phone, 'points' => 40]);

    return [$restaurant, $session, $invoice];
}

it('exports all data held about a guest', function () {
    [$restaurant] = guestWithData('9800000009');

    $export = app(GuestPrivacyService::class)->export($restaurant, '9800000009');

    expect($export['phone'])->toBe('9800000009')
        ->and($export['loyalty']['points'])->toBe(40)
        ->and($export['visits'])->toHaveCount(1)
        ->and($export['visits'][0]['invoice']['total'])->toBe('400.00')
        ->and($export['visits'][0]['reviews'][0]['comment'])->toBe('Loved it')
        ->and($export['visits'][0]['orders'][0]['items'][0]['name'])->toBe('Biryani');
});

it('forgets a guest — anonymises PII but preserves the invoice', function () {
    [$restaurant, $session, $invoice] = guestWithData('9800000009');

    app(GuestPrivacyService::class)->forget($restaurant, '9800000009');

    // PII scrubbed…
    expect($session->fresh()->guest_phone)->toBeNull()
        ->and(Review::withoutGlobalScopes()->where('session_id', $session->id)->value('comment'))->toBeNull()
        ->and(Review::withoutGlobalScopes()->where('session_id', $session->id)->value('photos'))->toBeNull()
        ->and(LoyaltyAccount::withoutGlobalScopes()->where('phone', '9800000009')->exists())->toBeFalse();

    // …but the financial record survives, intact.
    $survivor = Invoice::withoutGlobalScopes()->find($invoice->id);
    expect($survivor)->not->toBeNull()
        ->and($survivor->total)->toBe('400.00');
});

it('lets an owner export via the route and blocks a non-owner', function () {
    [$restaurant] = guestWithData('9800000009');
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();
    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create();

    $this->actingAs($owner)->post(route('privacy.export'), ['phone' => '9800000009'])
        ->assertOk()
        ->assertHeader('content-type', 'application/json');

    $this->actingAs($waiter)->get(route('privacy'))->assertForbidden();
});
