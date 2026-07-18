<?php

namespace App\Services;

use App\Events\MenuAvailabilityChanged;
use App\Models\MenuItem;
use Illuminate\Support\Facades\DB;

/**
 * Tracks countable stock. An item with a null `stock_count` is untracked
 * (unlimited) and ignored. When a tracked item hits zero it auto-flips to sold
 * out and broadcasts, so the guest menu greys it the moment the last one is
 * ordered; restoring a rejected round brings it back.
 */
class StockService
{
    public function consume(MenuItem $item, int $qty): void
    {
        if ($item->stock_count === null || $qty <= 0) {
            return;
        }

        DB::transaction(function () use ($item, $qty): void {
            $locked = MenuItem::withoutGlobalScopes()->whereKey($item->id)->lockForUpdate()->first();

            if ($locked === null || $locked->stock_count === null) {
                return;
            }

            $newCount = max(0, $locked->stock_count - $qty);
            $soldOut = $newCount === 0 && $locked->is_available;

            $locked->update(['stock_count' => $newCount] + ($soldOut ? ['is_available' => false] : []));

            if ($soldOut) {
                MenuAvailabilityChanged::dispatch($locked);
            }
        });
    }

    public function restore(MenuItem $item, int $qty): void
    {
        if ($item->stock_count === null || $qty <= 0) {
            return;
        }

        DB::transaction(function () use ($item, $qty): void {
            $locked = MenuItem::withoutGlobalScopes()->whereKey($item->id)->lockForUpdate()->first();

            if ($locked === null || $locked->stock_count === null) {
                return;
            }

            // If it had auto-sold-out (0 and unavailable), it's back in stock now.
            $backInStock = $locked->stock_count === 0 && ! $locked->is_available;

            $locked->update(['stock_count' => $locked->stock_count + $qty] + ($backInStock ? ['is_available' => true] : []));

            if ($backInStock) {
                MenuAvailabilityChanged::dispatch($locked);
            }
        });
    }
}
