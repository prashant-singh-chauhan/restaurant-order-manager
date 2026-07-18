<?php

namespace App\Actions;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\SessionStatus;
use App\Enums\TableStatus;
use App\Models\Invoice;
use App\Models\InvoiceCounter;
use App\Models\Payment;
use App\Models\TableSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reopens a billed-but-unpaid tab so the guests can order another round. The
 * generated invoice is discarded and its number returned to the sequence — the
 * gateway order it carried is simply abandoned (Razorpay orders expire unpaid),
 * and the next bill mints a fresh order for the new total.
 *
 * Two guardrails protect the invariants we cannot break:
 *  - A paid or partly-collected bill is never reopened (money has moved).
 *  - The number is only released if this invoice still holds the *latest* number
 *    for its restaurant/fiscal-year, so deleting it never leaves a gap. If a
 *    later bill was already issued, reopening is refused — void via a manager.
 */
class ReopenBillAction
{
    public function handle(TableSession $session): TableSession
    {
        $invoice = Invoice::withoutGlobalScopes()->where('session_id', $session->id)->first();

        if ($invoice !== null) {
            $this->guardReopenable($invoice);
        }

        DB::transaction(function () use ($session, $invoice): void {
            if ($invoice !== null) {
                $this->releaseInvoiceNumber($invoice);
                $invoice->delete();
            }

            $session->update(['status' => SessionStatus::Open]);
            $session->table?->update(['status' => TableStatus::Occupied]);
        });

        return $session;
    }

    private function guardReopenable(Invoice $invoice): void
    {
        if ($invoice->status === InvoiceStatus::Paid) {
            throw ValidationException::withMessages(['session' => __('A paid bill cannot be reopened.')]);
        }

        $hasMoney = Payment::withoutGlobalScopes()
            ->where('invoice_id', $invoice->id)
            ->where('status', PaymentStatus::Captured->value)
            ->exists();

        if ($hasMoney) {
            throw ValidationException::withMessages([
                'session' => __('Refund the collected payment before reopening this tab.'),
            ]);
        }
    }

    /**
     * Roll the per-fiscal-year counter back by one iff this invoice is the last
     * number issued — keeping the sequence gapless. Runs under the same row lock
     * that allocation uses (see Invoice::nextNumber).
     */
    private function releaseInvoiceNumber(Invoice $invoice): void
    {
        $seq = (int) last(explode('/', $invoice->invoice_no));

        $counter = InvoiceCounter::where('restaurant_id', $invoice->restaurant_id)
            ->where('fiscal_year', $invoice->fiscal_year)
            ->lockForUpdate()
            ->first();

        if ($counter === null || $counter->next_no !== $seq + 1) {
            throw ValidationException::withMessages([
                'session' => __('A later bill has already been issued; void this one via a manager instead of reopening.'),
            ]);
        }

        $counter->update(['next_no' => $seq]);
    }
}
