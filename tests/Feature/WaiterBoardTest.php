<?php

use App\Actions\PlaceOrderRoundAction;
use App\Enums\OrderItemStatus;
use App\Enums\PlacedByType;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

/**
 * @return array{0: Restaurant, 1: Table, 2: MenuItem}
 */
function waiterFloor(?string $tableZone = null): array
{
    $restaurant = Restaurant::factory()->create(['service_charge_pct' => 0]);
    $category = MenuCategory::factory()->forRestaurant($restaurant)->create();
    $item = MenuItem::factory()->forCategory($category)->create([
        'name' => ['en' => 'Masala Dosa'],
        'price' => 120,
        'is_available' => true,
    ]);
    $table = Table::factory()
        ->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())
        ->create(['zone' => $tableZone]);

    return [$restaurant, $table, $item];
}

it('lands a waiter round and a guest round in the same session — one bill', function () {
    [$restaurant, $table, $item] = waiterFloor();
    $session = TableSession::factory()->forTable($table)->create();

    // Guest orders first (default channel).
    app(PlaceOrderRoundAction::class)->handle($session, [['item_uuid' => $item->uuid, 'qty' => 1]], 'guest-1');

    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create();
    $this->actingAs($waiter);

    Livewire::test('waiter-board')
        ->call('selectTable', $table->id)
        ->set('draft', [$item->uuid => 2])
        ->call('placeRound');

    $orders = Order::withoutGlobalScopes()->where('session_id', $session->id)->get();

    expect($orders)->toHaveCount(2) // both channels, one open session
        ->and(TableSession::withoutGlobalScopes()->where('table_id', $table->id)->count())->toBe(1);
});

it('records placed_by per channel', function () {
    [$restaurant, $table, $item] = waiterFloor();
    $session = TableSession::factory()->forTable($table)->create();

    app(PlaceOrderRoundAction::class)->handle($session, [['item_uuid' => $item->uuid, 'qty' => 1]], 'guest-1');

    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create();
    $this->actingAs($waiter);

    Livewire::test('waiter-board')
        ->call('selectTable', $table->id)
        ->set('draft', [$item->uuid => 1])
        ->call('placeRound');

    $guestOrder = Order::withoutGlobalScopes()->where('session_id', $session->id)->where('placed_by_type', PlacedByType::Guest->value)->first();
    $waiterOrder = Order::withoutGlobalScopes()->where('session_id', $session->id)->where('placed_by_type', PlacedByType::Waiter->value)->first();

    expect($guestOrder)->not->toBeNull()
        ->and($guestOrder->placed_by_id)->toBeNull()
        ->and($waiterOrder)->not->toBeNull()
        ->and($waiterOrder->placed_by_id)->toBe($waiter->id);
});

it('forbids a waiter from opening a table outside their zone', function () {
    [$restaurant, $tableB] = waiterFloor('B');
    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create(['zone' => 'A']);
    $this->actingAs($waiter);

    Livewire::test('waiter-board')->call('open', $tableB->id)->assertForbidden();

    expect(TableSession::withoutGlobalScopes()->where('table_id', $tableB->id)->count())->toBe(0);
});

it('lets a zoned waiter open a table in their own zone', function () {
    [$restaurant, $tableA] = waiterFloor('A');
    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create(['zone' => 'A']);
    $this->actingAs($waiter);

    Livewire::test('waiter-board')->call('open', $tableA->id);

    expect(TableSession::withoutGlobalScopes()->where('table_id', $tableA->id)->where('status', 'open')->count())->toBe(1)
        ->and($tableA->fresh()->status->value)->toBe('occupied');
});

it('marks a ready item as served', function () {
    [$restaurant, $table, $item] = waiterFloor();
    $session = TableSession::factory()->forTable($table)->create();
    $order = Order::factory()->forSession($session)->create();
    $orderItem = OrderItem::factory()->forOrder($order)->create([
        'item_id' => $item->id,
        'status' => OrderItemStatus::Ready,
    ]);

    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create();
    $this->actingAs($waiter);

    Livewire::test('waiter-board')
        ->call('selectTable', $table->id)
        ->call('markServed', $orderItem->id);

    expect($orderItem->fresh()->status)->toBe(OrderItemStatus::Served)
        ->and($orderItem->fresh()->served_at)->not->toBeNull();
});
