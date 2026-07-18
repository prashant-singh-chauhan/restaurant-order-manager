<?php

namespace App\Services;

use App\Exceptions\PlanLimitException;
use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;

/**
 * The single place plan limits are enforced. Callers ask before they create — a
 * limit is a business rule, so it lives in the action layer, never only in a
 * hidden UI button (spec §9). `null` limit = unlimited.
 */
class PlanGate
{
    /**
     * @throws PlanLimitException when adding this many would exceed the plan.
     */
    public function ensureWithinLimit(Restaurant $restaurant, string $resource, int $adding = 1): void
    {
        $limit = $restaurant->planLimit($resource);

        if ($limit === null) {
            return; // unlimited
        }

        $current = $this->currentCount($restaurant, $resource);

        if ($current + $adding > $limit) {
            throw new PlanLimitException($resource, $limit, $current);
        }
    }

    private function currentCount(Restaurant $restaurant, string $resource): int
    {
        $model = match ($resource) {
            'tables' => Table::class,
            'outlets' => Outlet::class,
            'staff' => User::class,
            default => null,
        };

        if ($model === null) {
            return 0;
        }

        return $model::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->count();
    }
}
