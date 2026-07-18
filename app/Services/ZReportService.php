<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\OrderItemStatus;
use App\Models\Invoice;
use App\Models\OrderItem;
use App\Models\Restaurant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * End-of-day Z-report: paid sales, tax collected, a breakdown by payment mode,
 * and voids over a date range. Money is summed with bcmath, never float.
 */
class ZReportService
{
    /**
     * @return array<string, mixed>
     */
    public function for(Restaurant $restaurant, Carbon $from, Carbon $to): array
    {
        $invoices = Invoice::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('status', InvoiceStatus::Paid->value)
            ->whereBetween('paid_at', [$from, $to])
            ->get();

        $byMode = $invoices
            ->groupBy(fn (Invoice $invoice) => $invoice->payment_mode?->value ?? 'unknown')
            ->map(fn (Collection $group) => [
                'count' => $group->count(),
                'total' => $this->sum($group, 'total'),
            ])
            ->all();

        $voidedItems = OrderItem::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('status', OrderItemStatus::Voided->value)
            ->whereBetween('voided_at', [$from, $to])
            ->count();

        return [
            'from' => $from->toDateTimeString(),
            'to' => $to->toDateTimeString(),
            'invoice_count' => $invoices->count(),
            'gross_sales' => $this->sum($invoices, 'total'),
            'total_tax' => $this->sum($invoices, 'tax'),
            'total_service_charge' => $this->sum($invoices, 'service_charge'),
            'total_discount' => $this->sum($invoices, 'discount'),
            'by_mode' => $byMode,
            'voided_items' => $voidedItems,
        ];
    }

    /**
     * @param  Collection<int, Invoice>  $invoices
     */
    private function sum(Collection $invoices, string $field): string
    {
        return $invoices->reduce(
            fn (string $carry, Invoice $invoice): string => bcadd($carry, (string) $invoice->{$field}, 2),
            '0',
        );
    }
}
