<?php

use App\Actions\GenerateInvoiceAction;
use App\Actions\PlaceOrderRoundAction;
use App\Actions\RequestBillAction;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\PlacedByType;
use App\Enums\SessionStatus;
use App\Events\BillRequested;
use App\Models\Invoice;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/**
 * A session with one accepted item of the given price.
 */
function billableSession(int $price = 200, float $serviceCharge = 10, string $taxMode = 'gst'): TableSession
{
    $restaurant = Restaurant::factory()->create([
        'service_charge_pct' => $serviceCharge,
        'tax_mode' => $taxMode,
    ]);
    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create();
    $session = TableSession::factory()->forTable($table)->create();
    $order = Order::factory()->forSession($session)->create(['status' => OrderStatus::Accepted]);
    OrderItem::factory()->forOrder($order)->create([
        'unit_price' => $price,
        'qty' => 1,
        'status' => OrderItemStatus::Accepted,
    ]);

    return $session;
}

it('generates gapless invoice numbers per restaurant', function () {
    $restaurant = Restaurant::factory()->create();
    $action = new GenerateInvoiceAction;

    $numbers = collect(range(1, 5))->map(function () use ($restaurant, $action) {
        $session = TableSession::factory()
            ->forTable(Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create())
            ->create();

        return $action->handle($session)->invoice_no;
    });

    expect($numbers->all())->toBe([
        '2026-27/0001', '2026-27/0002', '2026-27/0003', '2026-27/0004', '2026-27/0005',
    ]);
});

it('numbers invoices independently per restaurant and resets each fiscal year', function () {
    $restaurantA = Restaurant::factory()->create();
    $restaurantB = Restaurant::factory()->create();
    $action = new GenerateInvoiceAction;

    $invoiceA = $action->handle(TableSession::factory()->forTable(
        Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurantA)->create())->create()
    )->create());
    $invoiceB = $action->handle(TableSession::factory()->forTable(
        Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurantB)->create())->create()
    )->create());

    expect($invoiceA->invoice_no)->toBe('2026-27/0001')
        ->and($invoiceB->invoice_no)->toBe('2026-27/0001'); // independent counters

    $this->travelTo(now()->addYear()->setMonth(5)); // next fiscal year (May)

    $invoiceNextYear = $action->handle(TableSession::factory()->forTable(
        Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurantA)->create())->create()
    )->create());

    expect($invoiceNextYear->invoice_no)->toBe('2027-28/0001'); // sequence reset
});

it('produces one invoice whose totals equal computeTotals (one engine, two readers)', function () {
    $session = billableSession(price: 200, serviceCharge: 10, taxMode: 'gst');
    $totals = $session->computeTotals();

    $invoice = (new GenerateInvoiceAction)->handle($session);

    expect((string) $invoice->subtotal)->toBe($totals['subtotal'])
        ->and((string) $invoice->service_charge)->toBe($totals['service_charge'])
        ->and((string) $invoice->tax)->toBe($totals['tax'])
        ->and((string) $invoice->total)->toBe($totals['total'])
        ->and($totals['total'])->toBe('230.00'); // 200 + 20 + 10 GST
});

it('splits GST into CGST/SGST for tax_mode gst and charges nothing for none', function () {
    $gst = billableSession(price: 200, serviceCharge: 0, taxMode: 'gst');
    $gstInvoice = (new GenerateInvoiceAction)->handle($gst);

    expect((string) $gstInvoice->tax)->toBe('10.00')
        ->and($gstInvoice->tax_breakup['cgst'])->toBe('5.00')
        ->and($gstInvoice->tax_breakup['sgst'])->toBe('5.00')
        ->and((string) $gstInvoice->total)->toBe('210.00');

    $none = billableSession(price: 200, serviceCharge: 0, taxMode: 'none');
    $noneInvoice = (new GenerateInvoiceAction)->handle($none);

    expect((string) $noneInvoice->tax)->toBe('0.00')
        ->and((string) $noneInvoice->total)->toBe('200.00');
});

it('never invoices a session twice', function () {
    $session = billableSession();
    $action = new GenerateInvoiceAction;

    $first = $action->handle($session);
    $second = $action->handle($session);

    expect($second->id)->toBe($first->id)
        ->and(Invoice::withoutGlobalScopes()->where('session_id', $session->id)->count())->toBe(1);
});

it('marks the session bill_requested and broadcasts, then blocks new rounds', function () {
    Event::fake([BillRequested::class]);
    $restaurant = Restaurant::factory()->create();
    $item = MenuItem::factory()
        ->forCategory(MenuCategory::factory()->forRestaurant($restaurant)->create())
        ->create(['is_available' => true]);
    $session = TableSession::factory()->forTable(
        Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create()
    )->create();

    (new RequestBillAction)->handle($session);

    expect($session->fresh()->status)->toBe(SessionStatus::BillRequested);
    Event::assertDispatched(BillRequested::class);

    expect(fn () => (new PlaceOrderRoundAction)->handle(
        $session->fresh(),
        [['item_uuid' => $item->uuid, 'qty' => 1]],
        'after-bill',
        PlacedByType::Guest,
    ))->toThrow(ValidationException::class);
});
