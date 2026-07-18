<?php

use App\Actions\ProcessPaymentCapturedAction;
use App\Contracts\PaymentGateway;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMode;
use App\Jobs\ReconcilePayments;
use App\Models\Invoice;
use App\Models\Outlet;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('services.razorpay.key', 'test-key');
    config()->set('services.razorpay.secret', 'test-secret');
});

function reconcilableInvoice(string $orderId, string $total = '230.00'): Invoice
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

function runReconcile(): void
{
    app(ReconcilePayments::class)->handle(
        app(PaymentGateway::class),
        app(ProcessPaymentCapturedAction::class),
    );
}

it('recovers a captured payment whose webhook never arrived', function () {
    $invoice = reconcilableInvoice('order_LOST');

    Http::fake([
        'api.razorpay.com/v1/orders/order_LOST/payments' => Http::response([
            'items' => [
                ['id' => 'pay_LOST', 'status' => 'captured', 'amount' => 23000, 'order_id' => 'order_LOST'],
            ],
        ], 200),
    ]);

    runReconcile();

    $invoice->refresh();

    expect($invoice->status)->toBe(InvoiceStatus::Paid)
        ->and($invoice->payment_mode)->toBe(PaymentMode::Upi)
        ->and(Payment::withoutGlobalScopes()->where('gateway_ref', 'pay_LOST')->count())->toBe(1);
});

it('is idempotent — a second sweep banks no duplicate', function () {
    reconcilableInvoice('order_TWICE');

    Http::fake([
        'api.razorpay.com/v1/orders/order_TWICE/payments' => Http::response([
            'items' => [['id' => 'pay_TWICE', 'status' => 'captured', 'amount' => 23000]],
        ], 200),
    ]);

    runReconcile();
    runReconcile();

    expect(Payment::withoutGlobalScopes()->where('gateway_ref', 'pay_TWICE')->count())->toBe(1);
});

it('ignores non-captured payments on the order', function () {
    $invoice = reconcilableInvoice('order_PENDING');

    Http::fake([
        'api.razorpay.com/v1/orders/order_PENDING/payments' => Http::response([
            'items' => [['id' => 'pay_AUTH', 'status' => 'authorized', 'amount' => 23000]],
        ], 200),
    ]);

    runReconcile();

    expect($invoice->fresh()->status)->toBe(InvoiceStatus::Unpaid)
        ->and(Payment::withoutGlobalScopes()->count())->toBe(0);
});
