<?php

use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Events\MenuAvailabilityChanged;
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
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

/**
 * @return array{0: User, 1: Order, 2: MenuItem}
 */
function kitchenTicket(array $itemAttributes = [], array $menuAttributes = []): array
{
    $restaurant = Restaurant::factory()->create();
    $kitchen = User::factory()->forRestaurant($restaurant)->role('kitchen')->create();
    $menuItem = MenuItem::factory()->forCategory(MenuCategory::factory()->forRestaurant($restaurant)->create())->create($menuAttributes);

    $session = TableSession::factory()->forTable(Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create())->create();
    $order = Order::factory()->forSession($session)->create(['status' => OrderStatus::Accepted]);
    OrderItem::factory()->forOrder($order)->create($itemAttributes + [
        'item_id' => $menuItem->id,
        'station' => 'kitchen',
        'status' => OrderItemStatus::Accepted,
        'qty' => 2,
    ]);

    return [$kitchen, $order, $menuItem];
}

it('bumps a whole ticket one step at once', function () {
    [$kitchen, $order] = kitchenTicket();
    OrderItem::factory()->forOrder($order)->create(['station' => 'kitchen', 'status' => OrderItemStatus::Preparing]);

    Livewire::actingAs($kitchen)->test('kds-board')->call('bumpOrder', $order->id);

    $items = OrderItem::withoutGlobalScopes()->where('order_id', $order->id)->pluck('status');

    // Accepted -> Preparing, Preparing -> Ready (each advanced exactly one step).
    expect($items)->toContain(OrderItemStatus::Preparing)
        ->and($items)->toContain(OrderItemStatus::Ready);
});

it('recalls an item back one state after an accidental bump', function () {
    [$kitchen, $order] = kitchenTicket(['status' => OrderItemStatus::Ready, 'ready_at' => now()]);
    $item = OrderItem::withoutGlobalScopes()->where('order_id', $order->id)->first();

    Livewire::actingAs($kitchen)->test('kds-board')->call('recall', $item->id);

    expect($item->fresh()->status)->toBe(OrderItemStatus::Preparing)
        ->and($item->fresh()->ready_at)->toBeNull();
});

it('86s a dish from the line and broadcasts availability', function () {
    Event::fake([MenuAvailabilityChanged::class]);
    [$kitchen, $order, $menuItem] = kitchenTicket(menuAttributes: ['is_available' => true]);
    $item = OrderItem::withoutGlobalScopes()->where('order_id', $order->id)->first();

    Livewire::actingAs($kitchen)->test('kds-board')->call('eightySix', $item->id);

    expect($menuItem->fresh()->is_available)->toBeFalse();
    Event::assertDispatched(MenuAvailabilityChanged::class);
});

it('shows all-day totals summed across tickets', function () {
    [$kitchen, $order] = kitchenTicket(['item_name_snapshot' => 'Biryani', 'qty' => 2]);
    // Another ticket with more of the same dish.
    $order2 = Order::factory()->forSession($order->session)->create(['status' => OrderStatus::Accepted]);
    OrderItem::factory()->forOrder($order2)->create([
        'station' => 'kitchen', 'status' => OrderItemStatus::Accepted,
        'item_name_snapshot' => 'Biryani', 'qty' => 3,
    ]);

    $board = Livewire::actingAs($kitchen)->test('kds-board');
    $allDay = $board->instance()->allDay;

    expect($allDay->firstWhere('item_name_snapshot', 'Biryani')->qty)->toEqual(5);
});

it('counts overdue tickets past their prep target', function () {
    [$kitchen, $order] = kitchenTicket(menuAttributes: ['prep_minutes' => 5]);
    // Age the item well past its 5-minute target.
    OrderItem::withoutGlobalScopes()->where('order_id', $order->id)->update(['created_at' => now()->subMinutes(20)]);

    $board = Livewire::actingAs($kitchen)->test('kds-board');

    expect($board->instance()->overdueCount)->toBe(1);
});
