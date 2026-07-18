<?php

namespace App\Actions;

use App\Contracts\PaymentGateway;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;

/**
 * Refunds every captured payment on an invoice through the gateway and marks the
 * invoice refunded. Used by reception when a guest was charged online and the
 * order is being reversed. Idempotent per payment — a payment already refunded
 * is skipped, so a retried refund never double-refunds. Always audited: money
 * leaving the till leaves a trail (§0.4).
 */
class RefundInvoiceAction
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    public function handle(Invoice $invoice, User $refundedBy, ?string $reason = null): Invoice
    {
        $captured = Payment::withoutGlobalScopes()
            ->where('invoice_id', $invoice->id)
            ->where('status', PaymentStatus::Captured->value)
            ->get();

        foreach ($captured as $payment) {
            $this->gateway->refund($payment->gateway_ref, (string) $payment->amount);

            $payment->update([
                'status' => PaymentStatus::Refunded,
                'refunded_at' => now(),
            ]);
        }

        ActivityLog::record('invoice.refunded', $invoice, [
            'reason' => $reason,
            'amount' => $invoice->total,
            'refunded_by' => $refundedBy->id,
        ]);

        $invoice->update(['status' => InvoiceStatus::Refunded]);

        return $invoice;
    }
}
