<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\OrderItemStatus;
use App\Enums\SessionStatus;
use App\Models\Invoice;
use App\Models\MenuItem;
use App\Models\OrderItem;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\TableSession;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Owner intelligence over a date range: revenue, AOV, turnover, the peak-hour
 * shape of the day, and which dishes carry (or drag) the menu. All reads are
 * tenant-scoped by the caller's auth context.
 */
class AnalyticsService
{
    /**
     * @return array<string, mixed>
     */
    public function for(Restaurant $restaurant, CarbonInterface $from, CarbonInterface $to): array
    {
        $paid = fn () => Invoice::where('restaurant_id', $restaurant->id)
            ->where('status', InvoiceStatus::Paid->value)
            ->whereBetween('paid_at', [$from, $to]);

        $revenue = (float) $paid()->sum('total');
        $bills = $paid()->count();
        $tables = Table::where('restaurant_id', $restaurant->id)->count();
        $covers = TableSession::where('restaurant_id', $restaurant->id)
            ->where('status', SessionStatus::Closed->value)
            ->whereBetween('closed_at', [$from, $to])
            ->count();

        return [
            'revenue' => number_format($revenue, 2),
            'bills' => $bills,
            'aov' => number_format($bills > 0 ? $revenue / $bills : 0, 2),
            'turnover' => number_format($tables > 0 ? $covers / $tables : 0, 1),
            'peak_hours' => $this->peakHours($restaurant, $from, $to),
            'top_dishes' => $this->topDishes($restaurant, $from, $to),
            'dead_dishes' => $this->deadDishes($restaurant, $from, $to),
        ];
    }

    /**
     * Paid-bill counts per hour of day (0–23), zero-filled.
     *
     * @return array<int, int>
     */
    private function peakHours(Restaurant $restaurant, CarbonInterface $from, CarbonInterface $to): array
    {
        $counts = Invoice::where('restaurant_id', $restaurant->id)
            ->where('status', InvoiceStatus::Paid->value)
            ->whereBetween('paid_at', [$from, $to])
            ->get(['paid_at'])
            ->groupBy(fn (Invoice $i) => (int) $i->paid_at->format('G'))
            ->map->count();

        return collect(range(0, 23))->mapWithKeys(fn (int $h) => [$h => (int) ($counts[$h] ?? 0)])->all();
    }

    /**
     * @return Collection<int, object{name: string, qty: int}>
     */
    private function topDishes(Restaurant $restaurant, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return OrderItem::where('restaurant_id', $restaurant->id)
            ->where('status', '!=', OrderItemStatus::Voided->value)
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('item_name_snapshot as name, SUM(qty) as qty')
            ->groupBy('item_name_snapshot')
            ->orderByDesc('qty')
            ->limit(5)
            ->get();
    }

    /**
     * Available dishes that sold nothing in the window — candidates to cut.
     *
     * @return Collection<int, MenuItem>
     */
    private function deadDishes(Restaurant $restaurant, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $sold = OrderItem::where('restaurant_id', $restaurant->id)
            ->whereBetween('created_at', [$from, $to])
            ->pluck('item_id')
            ->filter()
            ->unique();

        return MenuItem::where('restaurant_id', $restaurant->id)
            ->where('is_available', true)
            ->whereNotIn('id', $sold)
            ->limit(10)
            ->get();
    }
}
