<?php

namespace App\Services;

use App\Models\MenuItem;
use App\Models\OrderItem;
use Illuminate\Support\Collection;

/**
 * "Goes well with…" suggestions from real order history: items most often ordered
 * in the same order as what's already in the cart, at this restaurant. Pure
 * co-occurrence — deterministic and tenant-scoped; a Gemini re-rank can layer on
 * top later without changing this contract.
 */
class UpsellService
{
    /**
     * @param  array<int, int>  $itemIds  the item ids already in the cart
     * @return Collection<int, MenuItem>
     */
    public function suggestFor(int $restaurantId, array $itemIds, int $limit = 3): Collection
    {
        if ($itemIds === []) {
            return collect();
        }

        $coOccurring = OrderItem::withoutGlobalScopes()
            ->where('order_items.restaurant_id', $restaurantId)
            ->whereIn('order_items.order_id', function ($query) use ($restaurantId, $itemIds) {
                $query->select('order_id')
                    ->from('order_items')
                    ->where('restaurant_id', $restaurantId)
                    ->whereIn('item_id', $itemIds);
            })
            ->whereNotIn('order_items.item_id', $itemIds)
            ->selectRaw('order_items.item_id, COUNT(*) as pairings')
            ->groupBy('order_items.item_id')
            ->orderByDesc('pairings')
            ->limit($limit)
            ->pluck('order_items.item_id');

        if ($coOccurring->isEmpty()) {
            return collect();
        }

        // Preserve the co-occurrence ranking, and only suggest what's on sale now.
        $items = MenuItem::withoutGlobalScopes()
            ->whereIn('id', $coOccurring)
            ->where('is_available', true)
            ->get()
            ->keyBy('id');

        return $coOccurring
            ->map(fn (int $id) => $items->get($id))
            ->filter()
            ->values();
    }
}
