<?php

use App\Enums\InvoiceStatus;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\SessionStatus;
use App\Models\Invoice;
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

it('shows live sales, floor value and open tables to the owner', function () {
    $restaurant = Restaurant::factory()->create(['service_charge_pct' => 0, 'tax_mode' => 'none']);
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();
    $outlet = Outlet::factory()->forRestaurant($restaurant)->create();

    MenuItem::factory()->count(3)->forCategory(MenuCategory::factory()->forRestaurant($restaurant)->create())->create(['is_available' => true]);

    // A bill settled today.
    $closed = TableSession::factory()->forTable(Table::factory()->forOutlet($outlet)->create())->create(['status' => SessionStatus::Closed]);
    Invoice::factory()->forSession($closed)->create(['status' => InvoiceStatus::Paid, 'paid_at' => now(), 'total' => '500.00']);

    // A table on the floor now with a ₹200 order.
    $open = TableSession::factory()->forTable(Table::factory()->forOutlet($outlet)->create(['name' => 'T-01']))->create();
    $order = Order::factory()->forSession($open)->create(['status' => OrderStatus::Accepted]);
    OrderItem::factory()->forOrder($order)->create(['unit_price' => 200, 'qty' => 1, 'status' => OrderItemStatus::Accepted]);

    Livewire::actingAs($owner)->test('owner-dashboard')
        ->assertSee('Sales today')
        ->assertSee('500.00')   // settled today
        ->assertSee('On the floor now')
        ->assertSee('200.00')   // live floor value
        ->assertSee('T-01');    // the open table
});

it('reflects a newly placed order on refresh (realtime path)', function () {
    $restaurant = Restaurant::factory()->create(['service_charge_pct' => 0, 'tax_mode' => 'none']);
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();
    $open = TableSession::factory()->forTable(Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create(['name' => 'T-07']))->create();

    $component = Livewire::actingAs($owner)->test('owner-dashboard')->assertSee('T-07');

    // A round lands (what the Echo listener would trigger a $refresh for)…
    Order::factory()->forSession($open)->create(['status' => OrderStatus::Placed]);

    // …the board re-reads the truth and shows the pending-order ring/count.
    $component->call('$refresh')->assertSee('1 rounds');
});
