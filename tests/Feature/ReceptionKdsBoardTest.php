<?php

use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\ServiceRequestStatus;
use App\Enums\Station;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\ServiceRequest;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Event::fake(); // boards dispatch broadcast events; don't hit the wire in tests
});

/**
 * @return array{0: Restaurant, 1: TableSession}
 */
function openSessionFor(Restaurant $restaurant): array
{
    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create();
    $session = TableSession::factory()->forTable($table)->create();

    return [$restaurant, $session];
}

it('shows open tables to reception and accepts a placed round', function () {
    $restaurant = Restaurant::factory()->create();
    [, $session] = openSessionFor($restaurant);
    $order = Order::factory()->forSession($session)->create(['status' => OrderStatus::Placed]);
    OrderItem::factory()->forOrder($order)->create(['status' => OrderItemStatus::Placed]);

    $this->actingAs(User::factory()->forRestaurant($restaurant)->role('receptionist')->create());

    Livewire::test('reception-board')
        ->assertSee($session->table->name)
        ->call('accept', $order->id);

    expect($order->fresh()->status)->toBe(OrderStatus::Accepted);
});

it('lets reception acknowledge a service request', function () {
    $restaurant = Restaurant::factory()->create();
    [, $session] = openSessionFor($restaurant);
    $request = ServiceRequest::factory()->forSession($session)->create();

    $this->actingAs(User::factory()->forRestaurant($restaurant)->role('receptionist')->create());

    Livewire::test('reception-board')
        ->call('acknowledge', $request->id);

    expect($request->fresh()->status)->toBe(ServiceRequestStatus::Acknowledged);
});

it('does not show another tenant\'s tables on the reception board', function () {
    $restaurantA = Restaurant::factory()->create();
    $restaurantB = Restaurant::factory()->create();
    [, $sessionB] = openSessionFor($restaurantB);
    $tableNameB = $sessionB->table->name; // capture before acting — Table is tenant-scoped

    $this->actingAs(User::factory()->forRestaurant($restaurantA)->role('receptionist')->create());

    Livewire::test('reception-board')->assertDontSee($tableNameB);
});

it('shows station tickets on the KDS and bumps an item forward', function () {
    $restaurant = Restaurant::factory()->create();
    [, $session] = openSessionFor($restaurant);
    $order = Order::factory()->forSession($session)->create();
    $item = OrderItem::factory()->forOrder($order)->create([
        'status' => OrderItemStatus::Accepted,
        'station' => Station::Kitchen,
    ]);

    $this->actingAs(User::factory()->forRestaurant($restaurant)->role('kitchen')->create());

    Livewire::test('kds-board')
        ->assertSee($item->item_name_snapshot)
        ->call('bump', $item->id);

    expect($item->fresh()->status)->toBe(OrderItemStatus::Preparing);
});

it('filters the KDS by station', function () {
    $restaurant = Restaurant::factory()->create();
    [, $session] = openSessionFor($restaurant);
    $order = Order::factory()->forSession($session)->create();
    $barItem = OrderItem::factory()->forOrder($order)->create([
        'status' => OrderItemStatus::Accepted,
        'station' => Station::Bar,
    ]);

    $this->actingAs(User::factory()->forRestaurant($restaurant)->role('kitchen')->create());

    Livewire::test('kds-board')
        ->assertDontSee($barItem->item_name_snapshot) // default station = kitchen
        ->call('setStation', 'bar')
        ->assertSee($barItem->item_name_snapshot);
});
