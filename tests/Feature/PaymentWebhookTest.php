<?php

use App\Actions\PrepareBillAction;
use App\Actions\SettleInvoiceAction;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMode;
use App\Enums\PaymentStatus;
use App\Enums\SessionStatus;
use App\Enums\TableStatus;
use App\Events\PaymentSucceeded;
use App\Models\Invoice;
use App\Models\Outlet;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('services.razorpay.key', 'test-key');
    config()->set('services.razorpay.secret', 'test-secret');
    config()->set('services.razorpay.webhook_secret', 'test-webhook-secret');
});

function webhookInvoice(?string $orderId = 'order_TEST', string $total = '230.00'): Invoice
{
    $restaurant = Restaurant::factory()->create();
    $table = Table::factory()
        ->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())
        ->create(['status' => TableStatus::Occupied]);
    $session = TableSession::factory()->forTable($table)->create();

    return Invoice::factory()->forSession($session)->create([
        'total' => $total,
        'gateway_order_id' => $orderId,
        'status' => InvoiceStatus::Unpaid,
    ]);
}

/**
 * @param  array<string, mixed>  $payload
 */
function capturedPayload(string $orderId, string $paymentId, int $paise, string $eventId = 'evt_1'): array
{
    return [
        'id' => $eventId,
        'event' => 'payment.captured',
        'payload' => ['payment' => ['entity' => [
            'id' => $paymentId,
            'order_id' => $orderId,
            'amount' => $paise,
            'currency' => 'INR',
        ]]],
    ];
}

/**
 * @param  array<string, mixed>  $payload
 */
function postRazorpayWebhook(object $test, array $payload, string $secret = 'test-webhook-secret', ?string $signature = null)
{
    $body = json_encode($payload);
    $signature ??= hash_hmac('sha256', $body, $secret);

    return $test->call('POST', route('webhooks.razorpay'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_RAZORPAY_SIGNATURE' => $signature,
        'HTTP_X_RAZORPAY_EVENT_ID' => $payload['id'] ?? 'evt_x',
    ], $body);
}

it('records one payment however many times a webhook is replayed', function () {
    $invoice = webhookInvoice('order_R1');
    $payload = capturedPayload('order_R1', 'pay_R1', 23000, 'evt_R1');

    for ($i = 0; $i < 5; $i++) {
        postRazorpayWebhook($this, $payload)->assertOk();
    }

    expect(Payment::withoutGlobalScopes()->where('gateway_ref', 'pay_R1')->count())->toBe(1)
        ->and(WebhookEvent::where('event_id', 'evt_R1')->count())->toBe(1)
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Paid);
});

it('rejects a webhook with an invalid signature and persists nothing', function () {
    $invoice = webhookInvoice('order_R2');
    $payload = capturedPayload('order_R2', 'pay_R2', 23000, 'evt_R2');

    postRazorpayWebhook($this, $payload, signature: 'deadbeef')->assertStatus(400);

    expect(WebhookEvent::count())->toBe(0)
        ->and(Payment::withoutGlobalScopes()->count())->toBe(0)
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Unpaid);
});

it('settles the invoice, closes the session and frees the table on capture', function () {
    Event::fake([PaymentSucceeded::class]);
    $invoice = webhookInvoice('order_R3');

    postRazorpayWebhook($this, capturedPayload('order_R3', 'pay_R3', 23000, 'evt_R3'))->assertOk();

    $invoice->refresh();

    expect($invoice->status)->toBe(InvoiceStatus::Paid)
        ->and($invoice->payment_mode)->toBe(PaymentMode::Upi)
        ->and($invoice->session->fresh()->status)->toBe(SessionStatus::Closed)
        ->and($invoice->session->table->fresh()->status)->toBe(TableStatus::Free);

    Event::assertDispatched(PaymentSucceeded::class);
});

it('refunds the online capture when cash already settled the invoice (one winner)', function () {
    Http::fake(['api.razorpay.com/*' => Http::response(['id' => 'rfnd_1'], 200)]);
    $invoice = webhookInvoice('order_R4');

    // Cash beats the gateway to the punch.
    app(SettleInvoiceAction::class)->handle($invoice, PaymentMode::Cash);
    expect($invoice->fresh()->payment_mode)->toBe(PaymentMode::Cash);

    postRazorpayWebhook($this, capturedPayload('order_R4', 'pay_R4', 23000, 'evt_R4'))->assertOk();

    $payment = Payment::withoutGlobalScopes()->where('gateway_ref', 'pay_R4')->first();

    expect($payment->status)->toBe(PaymentStatus::Refunded)
        ->and($payment->refunded_at)->not->toBeNull()
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and($invoice->fresh()->payment_mode)->toBe(PaymentMode::Cash); // cash won, unchanged

    Http::assertSent(fn ($request) => str_contains($request->url(), '/pay_R4/refund'));
});

it('prepares a gateway order once and is idempotent', function () {
    Http::fake(['api.razorpay.com/v1/orders' => Http::response(['id' => 'order_NEW'], 200)]);
    $invoice = webhookInvoice(orderId: null);

    $action = app(PrepareBillAction::class);
    $action->handle($invoice);

    expect($invoice->fresh()->gateway_order_id)->toBe('order_NEW');

    $action->handle($invoice->fresh()); // re-requesting the bill mints no second order

    Http::assertSentCount(1);
});
