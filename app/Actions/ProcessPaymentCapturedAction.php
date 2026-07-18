<?php

namespace App\Actions;

use App\Contracts\PaymentGateway;
use App\Enums\Gateway;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMode;
use App\Enums\PaymentStatus;
use App\Events\PaymentSucceeded;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Banks a captured gateway payment and decides the outcome under a row lock on
 * the invoice. Three outcomes, one winner:
 *
 *  - replay  — this payment id is already banked (UNIQUE(gateway, gateway_ref)); no-op.
 *  - settled — the captures now cover the total; we settle the invoice and fire PaymentSucceeded.
 *  - partial — a split share landed but the total isn't covered yet; the invoice
 *              moves to PendingPayment and the tab stays open for the rest.
 *  - refund  — the invoice was already settled (in cash) before the capture landed;
 *              the double-pay is refunded so the guest is never charged twice.
 *
 * The gateway refund call is made after the transaction commits — a network call
 * must never be held inside a row lock. If the process dies in that window the
 * reconciliation sweep (Slice 2) finds the captured-but-unsettling payment and
 * refunds it, so no money is stranded.
 */
class ProcessPaymentCapturedAction
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    public function handle(Gateway $gateway, string $gatewayRef, string $gatewayOrderId, string $amount): ?Payment
    {
        if ($gatewayRef === '' || $gatewayOrderId === '') {
            return null;
        }

        /** @var array{payment: ?Payment, decision: string} $result */
        $result = DB::transaction(function () use ($gateway, $gatewayRef, $gatewayOrderId, $amount): array {
            $invoice = Invoice::withoutGlobalScopes()
                ->where('gateway_order_id', $gatewayOrderId)
                ->lockForUpdate()
                ->first();

            if ($invoice === null) {
                return ['payment' => null, 'decision' => 'unknown'];
            }

            $payment = Payment::firstOrCreate(
                ['gateway' => $gateway, 'gateway_ref' => $gatewayRef],
                [
                    'restaurant_id' => $invoice->restaurant_id,
                    'invoice_id' => $invoice->id,
                    'amount' => $amount,
                    'status' => PaymentStatus::Captured,
                    'captured_at' => now(),
                ],
            );

            if (! $payment->wasRecentlyCreated) {
                return ['payment' => $payment, 'decision' => 'replay'];
            }

            if ($invoice->status === InvoiceStatus::Paid) {
                // Cash beat us to it — this capture is a double-pay to be refunded.
                return ['payment' => $payment, 'decision' => 'refund'];
            }

            $captured = Payment::withoutGlobalScopes()
                ->where('invoice_id', $invoice->id)
                ->where('status', PaymentStatus::Captured->value)
                ->sum('amount');

            if (bccomp((string) $captured, (string) $invoice->total, 2) >= 0) {
                app(SettleInvoiceAction::class)->handle($invoice, PaymentMode::Upi);

                return ['payment' => $payment, 'decision' => 'settled'];
            }

            // A split share landed but the bill isn't covered yet — keep the tab open.
            $invoice->update(['status' => InvoiceStatus::PendingPayment]);

            return ['payment' => $payment, 'decision' => 'partial'];
        });

        return $this->finalise($result['payment'], $result['decision']);
    }

    private function finalise(?Payment $payment, string $decision): ?Payment
    {
        if ($payment === null) {
            return null;
        }

        if ($decision === 'settled') {
            PaymentSucceeded::dispatch($payment->invoice, $payment);
        }

        if ($decision === 'refund') {
            $this->gateway->refund($payment->gateway_ref, (string) $payment->amount);

            $payment->update([
                'status' => PaymentStatus::Refunded,
                'refunded_at' => now(),
            ]);

            Log::info('Refunded a double-payment on an already-settled invoice.', [
                'payment_id' => $payment->id,
                'invoice_id' => $payment->invoice_id,
            ]);
        }

        return $payment;
    }
}
