<?php

use App\Actions\SettleInvoiceAction;
use App\Enums\InvoiceStatus;
use App\Enums\OrderItemStatus;
use App\Enums\PaymentMode;
use App\Enums\SessionStatus;
use App\Events\OrderItemStatusUpdated;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use App\Services\ZReportService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

it('settles an invoice, closes the session, and frees the table', function () {
    $restaurant = Restaurant::factory()->create();
    $table = Table::factory()
        ->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())
        ->create(['status' => 'occupied']);
    $session = TableSession::factory()->forTable($table)->billRequested()->create();
    $invoice = Invoice::factory()->forSession($session)->create();
    $staff = User::factory()->forRestaurant($restaurant)->role('receptionist')->create();

    (new SettleInvoiceAction)->handle($invoice, PaymentMode::Cash, $staff);

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($invoice->fresh()->payment_mode)->toBe(PaymentMode::Cash)
        ->and($session->fresh()->status)->toBe(SessionStatus::Closed)
        ->and($table->fresh()->status->value)->toBe('free');
});

it('voids an item with a valid manager PIN and writes an audit row', function () {
    Event::fake([OrderItemStatusUpdated::class]);
    $restaurant = Restaurant::factory()->create();
    User::factory()->forRestaurant($restaurant)->role('owner')->withPin('9999')->create();
    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create();
    $item = OrderItem::factory()
        ->forOrder(Order::factory()->create(['restaurant_id' => $restaurant->id]))
        ->create(['status' => OrderItemStatus::Accepted]);

    $this->actingAs($waiter)
        ->post(route('billing.items.void', $item), ['pin' => '9999', 'reason' => 'Spilled'])
        ->assertRedirect();

    expect($item->fresh()->status)->toBe(OrderItemStatus::Voided)
        ->and(ActivityLog::withoutGlobalScopes()->where('action', 'order_item.voided')->count())->toBe(1);
});

it('refuses to void without a valid manager PIN', function () {
    $restaurant = Restaurant::factory()->create();
    User::factory()->forRestaurant($restaurant)->role('owner')->withPin('9999')->create();
    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create();
    $item = OrderItem::factory()
        ->forOrder(Order::factory()->create(['restaurant_id' => $restaurant->id]))
        ->create(['status' => OrderItemStatus::Accepted]);

    $this->actingAs($waiter)
        ->post(route('billing.items.void', $item), ['pin' => '0000'])
        ->assertForbidden();

    expect($item->fresh()->status)->toBe(OrderItemStatus::Accepted)
        ->and(ActivityLog::withoutGlobalScopes()->count())->toBe(0);
});

it('aggregates paid sales by payment mode for the Z-report', function () {
    $restaurant = Restaurant::factory()->create();
    $staff = User::factory()->forRestaurant($restaurant)->role('receptionist')->create();
    $settle = new SettleInvoiceAction;

    foreach ([PaymentMode::Cash, PaymentMode::Upi] as $mode) {
        $session = TableSession::factory()
            ->forTable(Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create())
            ->create();
        $settle->handle(Invoice::factory()->forSession($session)->create(), $mode, $staff);
    }

    $report = (new ZReportService)->for($restaurant, now()->startOfDay(), now()->endOfDay());

    expect($report['invoice_count'])->toBe(2)
        ->and($report['gross_sales'])->toBe('460.00') // 230 + 230 from the factory
        ->and($report['by_mode'])->toHaveKey('cash')
        ->and($report['by_mode'])->toHaveKey('upi')
        ->and($report['by_mode']['cash']['total'])->toBe('230.00');
});
