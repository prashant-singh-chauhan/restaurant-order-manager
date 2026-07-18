<?php

namespace App\Actions;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMode;
use App\Enums\SessionStatus;
use App\Enums\TableStatus;
use App\Models\Invoice;
use App\Models\User;
use App\Services\LoyaltyService;
use Illuminate\Support\Facades\DB;

/**
 * Settles an invoice: marks it paid, closes the session, and frees the table.
 * Idempotent — settling an already-paid invoice is a no-op. Phase 7 dispatches
 * this from the payment webhook; Phase 6 calls it for cash/manual settlement.
 */
class SettleInvoiceAction
{
    public function handle(Invoice $invoice, PaymentMode $mode, ?User $settledBy = null): Invoice
    {
        if ($invoice->status === InvoiceStatus::Paid) {
            return $invoice;
        }

        DB::transaction(function () use ($invoice, $mode, $settledBy) {
            $invoice->update([
                'status' => InvoiceStatus::Paid,
                'payment_mode' => $mode,
                'paid_at' => now(),
                'settled_by_user_id' => $settledBy?->id,
            ]);

            $session = $invoice->session;

            if ($session) {
                $session->update(['status' => SessionStatus::Closed, 'closed_at' => now()]);
                $session->table?->update(['status' => TableStatus::Free]);
            }
        });

        // Award loyalty points (no-op unless the plan has loyalty and the tab
        // carries a guest phone; idempotent per invoice).
        app(LoyaltyService::class)->earnFor($invoice);

        return $invoice;
    }
}
