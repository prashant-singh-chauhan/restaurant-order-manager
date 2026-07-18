<?php

use App\Actions\ProcessPaymentCapturedAction;
use App\Enums\Gateway;
use App\Enums\InvoiceStatus;
use App\Enums\SessionStatus;
use App\Models\Invoice;
use App\Models\Outlet;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use App\Services\SplitBillCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function splitInvoice(string $total = '230.00', string $orderId = 'order_SPLIT'): Invoice
{
    $restaurant = Restaurant::factory()->create();
    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create();
    $session = TableSession::factory()->forTable($table)->create();

    return Invoice::factory()->forSession($session)->create([
        'total' => $total,
        'gateway_order_id' => $orderId,
        'status' => InvoiceStatus::Unpaid,
    ]);
}

it('splits a total into equal shares that sum back to the total', function () {
    $calculator = new SplitBillCalculator;

    $shares = $calculator->equal('230.00', 3);

    expect($shares)->toBe(['76.68', '76.66', '76.66']);
    $calculator->assertCoversTotal('230.00', $shares); // no exception
});

it('accepts a custom split that covers the total and rejects one that does not', function () {
    $calculator = new SplitBillCalculator;

    $calculator->assertCoversTotal('230.00', ['100.00', '130.00']); // no exception

    expect(fn () => $calculator->assertCoversTotal('230.00', ['100.00', '100.00']))
        ->toThrow(ValidationException::class);
});

it('leaves the invoice pending until split payments cover the total', function () {
    $invoice = splitInvoice('230.00', 'order_P1');
    $action = app(ProcessPaymentCapturedAction::class);

    // First guest pays their share — the tab stays open.
    $action->handle(Gateway::Razorpay, 'pay_A', 'order_P1', '100.00');

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::PendingPayment)
        ->and($invoice->session->fresh()->status)->toBe(SessionStatus::Open);

    // Second guest pays the rest — now it settles and the tab closes.
    $action->handle(Gateway::Razorpay, 'pay_B', 'order_P1', '130.00');

    $invoice->refresh();

    expect($invoice->status)->toBe(InvoiceStatus::Paid)
        ->and($invoice->session->fresh()->status)->toBe(SessionStatus::Closed)
        ->and(Payment::withoutGlobalScopes()->where('invoice_id', $invoice->id)->count())->toBe(2);
});
