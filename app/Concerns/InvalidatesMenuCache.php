<?php

namespace App\Concerns;

use App\Services\MenuService;

/**
 * Bumps the tenant's menu cache version on any write, so the cached read model
 * ({@see MenuService}) never serves a stale menu — a stale menu is a wrong bill.
 * Applied to every model that composes the menu: categories, items, variants,
 * add-ons.
 */
trait InvalidatesMenuCache
{
    public static function bootInvalidatesMenuCache(): void
    {
        $invalidate = function ($model): void {
            if ($model->restaurant_id !== null) {
                app(MenuService::class)->invalidateFor($model->restaurant_id);
            }
        };

        static::saved($invalidate);
        static::deleted($invalidate);
    }
}
