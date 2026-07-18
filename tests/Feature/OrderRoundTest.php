<?php

use App\Http\Middleware\ResolveGuestSession;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A seated guest (cookie token "tok") at a table whose restaurant has one
 * available item "Chapati".
 *
 * @return array{0: TableSession, 1: MenuItem}
 */
function seatedSession(int $price = 100, bool $available = true, float $serviceCharge = 0): array
{
    $restaurant = Restaurant::factory()->create(['service_charge_pct' => $serviceCharge]);
    $category = MenuCategory::factory()->forRestaurant($restaurant)->create();
    $item = MenuItem::factory()->forCategory($category)->create([
        'name' => ['en' => 'Chapati'],
        'price' => $price,
        'is_available' => $available,
    ]);
    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create();
    $session = TableSession::factory()->forTable($table)->withToken('tok')->create();

    return [$session, $item];
}

/**
 * @param  array<int, array<string, mixed>>  $items
 */
function placeRound(array $items, string $key = 'k1')
{
    // withCredentials() so the test client sends the cookie with a JSON request
    // (a real browser fetch uses credentials: 'include').
    return test()
        ->withCredentials()
        ->withUnencryptedCookie(ResolveGuestSession::COOKIE, 'tok')
        ->withHeader('Idempotency-Key', $key)
        ->postJson(route('guest.api.rounds.store'), ['items' => $items]);
}

it('places a round using the server-side price, ignoring any client price', function () {
    [$session, $item] = seatedSession(price: 200);

    placeRound([['item_uuid' => $item->uuid, 'qty' => 2, 'price' => 1]])->assertSuccessful();

    $order = Order::withoutGlobalScopes()->where('session_id', $session->id)->with('items')->first();

    expect($order->items->first()->unit_price)->toBe('200.00')
        ->and($order->subtotal)->toBe('400.00');
});

it('is idempotent — the same Idempotency-Key yields one order', function () {
    [$session, $item] = seatedSession();

    placeRound([['item_uuid' => $item->uuid, 'qty' => 1]], 'same')->assertSuccessful();
    placeRound([['item_uuid' => $item->uuid, 'qty' => 1]], 'same')->assertSuccessful();

    expect(Order::withoutGlobalScopes()->where('session_id', $session->id)->count())->toBe(1);
});

it('attaches a second round to the same session and accumulates totals', function () {
    [$session, $item] = seatedSession(price: 100);

    placeRound([['item_uuid' => $item->uuid, 'qty' => 1]], 'r1')->assertSuccessful();
    placeRound([['item_uuid' => $item->uuid, 'qty' => 2]], 'r2')->assertSuccessful();

    $rounds = Order::withoutGlobalScopes()->where('session_id', $session->id)->orderBy('round_no')->get();

    expect($rounds->pluck('round_no')->all())->toBe([1, 2])
        ->and($session->fresh()->computeTotals()['subtotal'])->toBe('300.00');
});

it('rejects an item from another restaurant', function () {
    [$session] = seatedSession();
    $foreignItem = MenuItem::factory()->forCategory(MenuCategory::factory()->create())->create();

    placeRound([['item_uuid' => $foreignItem->uuid, 'qty' => 1]])->assertStatus(422);

    expect(Order::withoutGlobalScopes()->where('session_id', $session->id)->count())->toBe(0);
});

it('rejects an unavailable item', function () {
    [$session, $item] = seatedSession(available: false);

    placeRound([['item_uuid' => $item->uuid, 'qty' => 1]])->assertStatus(422);

    expect(Order::withoutGlobalScopes()->where('session_id', $session->id)->count())->toBe(0);
});

it('rejects orders once the tab is no longer open', function () {
    [$session, $item] = seatedSession();
    $session->update(['status' => 'bill_requested']);

    placeRound([['item_uuid' => $item->uuid, 'qty' => 1]])->assertStatus(422);
});

it('throttles more than 10 rounds per hour', function () {
    [, $item] = seatedSession();

    for ($i = 1; $i <= 10; $i++) {
        placeRound([['item_uuid' => $item->uuid, 'qty' => 1]], "k{$i}")->assertSuccessful();
    }

    placeRound([['item_uuid' => $item->uuid, 'qty' => 1]], 'k11')->assertStatus(429);
});

it('includes the service charge and GST in the totals', function () {
    [$session, $item] = seatedSession(price: 200, serviceCharge: 10);

    placeRound([['item_uuid' => $item->uuid, 'qty' => 1]])->assertSuccessful();

    $totals = $session->fresh()->computeTotals();

    // 200 subtotal + 20 service (10%) + 10 GST (5%) = 230 (default tax_mode = gst)
    expect($totals['subtotal'])->toBe('200.00')
        ->and($totals['service_charge'])->toBe('20.00')
        ->and($totals['tax'])->toBe('10.00')
        ->and($totals['total'])->toBe('230.00');
});

it('serves the menu and session over the guest API', function () {
    [$session, $item] = seatedSession();
    placeRound([['item_uuid' => $item->uuid, 'qty' => 1]])->assertSuccessful();

    test()->withCredentials()->withUnencryptedCookie(ResolveGuestSession::COOKIE, 'tok')
        ->getJson(route('guest.api.menu'))
        ->assertSuccessful()
        ->assertJsonPath('categories.0.items.0.name', 'Chapati');

    test()->withCredentials()->withUnencryptedCookie(ResolveGuestSession::COOKIE, 'tok')
        ->getJson(route('guest.api.session'))
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'open')
        ->assertJsonPath('data.totals.subtotal', '100.00');
});

it('rejects the guest API without a session cookie', function () {
    $this->getJson(route('guest.api.session'))->assertUnauthorized();
});
