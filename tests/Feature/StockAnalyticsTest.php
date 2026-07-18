<?php

use App\Actions\PlaceOrderRoundAction;
use App\Actions\RejectOrderRound;
use App\Enums\InvoiceStatus;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Events\MenuAvailabilityChanged;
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
use App\Services\AnalyticsService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

/**
 * @return array{0: TableSession, 1: MenuItem}
 */
function stockedSession(?int $stock): array
{
    $restaurant = Restaurant::factory()->create(['service_charge_pct' => 0, 'tax_mode' => 'none']);
    $item = MenuItem::factory()->forCategory(MenuCategory::factory()->forRestaurant($restaurant)->create())->create([
        'is_available' => true,
        'stock_count' => $stock,
    ]);
    $session = TableSession::factory()->forTable(Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create())->create();

    return [$session, $item];
}

it('flips an item to sold out and broadcasts when stock hits zero', function () {
    Event::fake([MenuAvailabilityChanged::class]);
    [$session, $item] = stockedSession(1);

    app(PlaceOrderRoundAction::class)->handle($session, [['item_uuid' => $item->uuid, 'qty' => 1]], 'k1');

    $item->refresh();

    expect($item->stock_count)->toBe(0)
        ->and($item->is_available)->toBeFalse();

    Event::assertDispatched(MenuAvailabilityChanged::class);
});

it('floors stock at zero and never goes negative on an over-order', function () {
    [$session, $item] = stockedSession(2);

    app(PlaceOrderRoundAction::class)->handle($session, [['item_uuid' => $item->uuid, 'qty' => 5]], 'k1');

    expect($item->fresh()->stock_count)->toBe(0);
});

it('leaves an untracked item unchanged', function () {
    [$session, $item] = stockedSession(null); // untracked

    app(PlaceOrderRoundAction::class)->handle($session, [['item_uuid' => $item->uuid, 'qty' => 3]], 'k1');

    expect($item->fresh()->stock_count)->toBeNull()
        ->and($item->fresh()->is_available)->toBeTrue();
});

it('restores stock and re-enables the dish when a round is rejected', function () {
    [$session, $item] = stockedSession(1);
    $staff = User::factory()->forRestaurant($session->restaurant)->role('receptionist')->create();

    $order = app(PlaceOrderRoundAction::class)->handle($session, [['item_uuid' => $item->uuid, 'qty' => 1]], 'k1');
    expect($item->fresh()->is_available)->toBeFalse(); // sold out by the order

    app(RejectOrderRound::class)->handle($order->fresh(), $staff, 'out of time');

    expect($item->fresh()->stock_count)->toBe(1)
        ->and($item->fresh()->is_available)->toBeTrue(); // back in stock
});

it('computes revenue, AOV and top dishes over a range', function () {
    $restaurant = Restaurant::factory()->create();
    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create();

    // Two paid bills today.
    foreach (['300.00', '500.00'] as $total) {
        $session = TableSession::factory()->forTable($table)->create();
        Invoice::factory()->forSession($session)->create(['status' => InvoiceStatus::Paid, 'paid_at' => now(), 'total' => $total]);
        $order = Order::factory()->forSession($session)->create(['status' => OrderStatus::Accepted]);
        OrderItem::factory()->forOrder($order)->create(['item_name_snapshot' => 'Biryani', 'qty' => 2, 'status' => OrderItemStatus::Served]);
    }

    $data = app(AnalyticsService::class)->for($restaurant, now()->startOfDay(), now()->endOfDay());

    expect($data['revenue'])->toBe('800.00')
        ->and($data['bills'])->toBe(2)
        ->and($data['aov'])->toBe('400.00')
        ->and($data['top_dishes']->first()->name)->toBe('Biryani')
        ->and((int) $data['top_dishes']->first()->qty)->toBe(4);
});
