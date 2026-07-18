<?php

namespace App\Actions;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\TableSession;
use App\Models\User;
use Illuminate\Database\QueryException;

/**
 * Generates the invoice for a session from the ONE totals engine
 * (TableSession::computeTotals). Exactly one invoice per session — enforced by
 * the fast-path check plus the session_id UNIQUE constraint.
 */
class GenerateInvoiceAction
{
    public function handle(TableSession $session, ?User $settledBy = null): Invoice
    {
        $existing = Invoice::withoutGlobalScopes()->where('session_id', $session->id)->first();

        if ($existing) {
            return $existing;
        }

        $totals = $session->computeTotals();
        $number = Invoice::nextNumber($session->restaurant);

        try {
            return Invoice::create([
                'restaurant_id' => $session->restaurant_id,
                'session_id' => $session->id,
                'invoice_no' => $number['invoice_no'],
                'fiscal_year' => $number['fiscal_year'],
                'subtotal' => $totals['subtotal'],
                'discount' => $totals['discount'],
                'service_charge' => $totals['service_charge'],
                'tax' => $totals['tax'],
                'tax_breakup' => $totals['tax_breakup'] ?: null,
                'rounding' => $totals['rounding'],
                'total' => $totals['total'],
                'status' => InvoiceStatus::Unpaid,
                'settled_by_user_id' => $settledBy?->id,
            ]);
        } catch (QueryException $e) {
            // Lost the race on the session_id UNIQUE — return the winning invoice.
            $winner = Invoice::withoutGlobalScopes()->where('session_id', $session->id)->first();

            if ($winner) {
                return $winner;
            }

            throw $e;
        }
    }
}
