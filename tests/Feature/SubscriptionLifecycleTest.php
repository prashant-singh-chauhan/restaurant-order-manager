<?php

use App\Actions\PlaceOrderRoundAction;
use App\Enums\SubscriptionStatus;
use App\Exceptions\SubscriptionInactiveException;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\Subscription;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

/**
 * @return array{0: TableSession, 1: MenuItem}
 */
function subscribedFloor(SubscriptionStatus $status): array
{
    $restaurant = Restaurant::factory()->create();
    Subscription::factory()->forRestaurant($restaurant)->status($status)->create();

    $category = MenuCategory::factory()->forRestaurant($restaurant)->create();
    $item = MenuItem::factory()->forCategory($category)->create(['is_available' => true]);
    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create();
    $session = TableSession::factory()->forTable($table)->create();

    return [$session, $item];
}

it('lets an active subscription place an order', function () {
    [$session, $item] = subscribedFloor(SubscriptionStatus::Active);

    $order = app(PlaceOrderRoundAction::class)->handle($session, [['item_uuid' => $item->uuid, 'qty' => 1]], 'k1');

    expect($order->exists)->toBeTrue();
});

it('soft-locks a past_due subscription — no new orders', function () {
    [$session, $item] = subscribedFloor(SubscriptionStatus::PastDue);

    expect(fn () => app(PlaceOrderRoundAction::class)->handle($session, [['item_uuid' => $item->uuid, 'qty' => 1]], 'k1'))
        ->toThrow(SubscriptionInactiveException::class);
});

it('makes a canceled subscription read-only — no new orders', function () {
    [$session, $item] = subscribedFloor(SubscriptionStatus::Canceled);

    expect(fn () => app(PlaceOrderRoundAction::class)->handle($session, [['item_uuid' => $item->uuid, 'qty' => 1]], 'k1'))
        ->toThrow(SubscriptionInactiveException::class);
});

it('leaves a restaurant with no subscription fully operational', function () {
    $restaurant = Restaurant::factory()->create(); // no subscription row
    $category = MenuCategory::factory()->forRestaurant($restaurant)->create();
    $item = MenuItem::factory()->forCategory($category)->create(['is_available' => true]);
    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create();
    $session = TableSession::factory()->forTable($table)->create();

    $order = app(PlaceOrderRoundAction::class)->handle($session, [['item_uuid' => $item->uuid, 'qty' => 1]], 'k1');

    expect($order->exists)->toBeTrue();
});

it('funnels a locked tenant\'s staff pages to the billing screen', function () {
    $restaurant = Restaurant::factory()->create();
    Subscription::factory()->forRestaurant($restaurant)->status(SubscriptionStatus::PastDue)->create();
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();

    $this->actingAs($owner)->get(route('menu'))->assertRedirect(route('billing'));

    // …but the billing page itself stays reachable so they can fix it.
    $this->actingAs($owner)->get(route('billing'))->assertOk()->assertSee('past due');
});

it('lets an operational tenant reach staff pages normally', function () {
    $restaurant = Restaurant::factory()->create();
    Subscription::factory()->forRestaurant($restaurant)->status(SubscriptionStatus::Active)->create();
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();

    $this->actingAs($owner)->get(route('menu'))->assertOk(); // not redirected to billing
});
