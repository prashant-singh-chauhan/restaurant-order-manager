<?php

namespace App\Jobs;

use App\Actions\ProcessPaymentCapturedAction;
use App\Contracts\PaymentGateway;
use App\Enums\Gateway;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMode;
use App\Models\Invoice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The safety net for webhooks that never arrived (or arrived and died mid-job).
 * Every couple of minutes it walks recent invoices that still carry a gateway
 * order but aren't cleanly settled, asks the gateway for the truth, and replays
 * each captured payment through {@see ProcessPaymentCapturedAction} — which is
 * idempotent, so a payment already banked is a no-op, an uncovered bill gets
 * settled, and a capture that raced a cash settlement gets refunded.
 *
 * Only Razorpay is live today; a card gateway would slot in the same loop.
 */
class ReconcilePayments implements ShouldQueue
{
    use Queueable;

    public function handle(PaymentGateway $gateway, ProcessPaymentCapturedAction $action): void
    {
        Invoice::withoutGlobalScopes()
            ->whereNotNull('gateway_order_id')
            ->where('created_at', '>=', now()->subDay())
            ->where(function ($query): void {
                // Not-yet-covered bills (a settle webhook may be lost) and cash/card
                // settled bills (an online capture may have raced in and need refund).
                $query->whereIn('status', [InvoiceStatus::Unpaid->value, InvoiceStatus::PendingPayment->value])
                    ->orWhere(function ($paid): void {
                        $paid->where('status', InvoiceStatus::Paid->value)
                            ->where('payment_mode', '!=', PaymentMode::Upi->value);
                    });
            })
            ->each(fn (Invoice $invoice) => $this->reconcile($gateway, $action, $invoice));
    }

    private function reconcile(PaymentGateway $gateway, ProcessPaymentCapturedAction $action, Invoice $invoice): void
    {
        try {
            $payments = $gateway->fetchPaymentsForOrder($invoice->gateway_order_id);
        } catch (Throwable $e) {
            Log::warning('Reconciliation could not reach the gateway for an order.', [
                'invoice_id' => $invoice->id,
                'order_id' => $invoice->gateway_order_id,
                'error' => $e->getMessage(),
            ]);

            return;
        }

        foreach ($payments as $payment) {
            if (($payment['status'] ?? null) !== 'captured') {
                continue;
            }

            $action->handle(
                gateway: Gateway::Razorpay,
                gatewayRef: (string) ($payment['id'] ?? ''),
                gatewayOrderId: $invoice->gateway_order_id,
                amount: bcdiv((string) ($payment['amount'] ?? 0), '100', 2),
            );
        }
    }
}
