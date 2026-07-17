<?php

namespace App\Concerns;

use App\Models\Restaurant;
use App\Models\Scopes\RestaurantScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Marks a model as tenant-scoped. Applies {@see RestaurantScope} to every query
 * and auto-fills `restaurant_id` from the authenticated staff user on create,
 * so application code never has to remember to set it.
 *
 * Every tenant model uses this trait — no exceptions. It is the single point
 * where tenant isolation is enforced, so it is tested harder than anything else.
 */
trait BelongsToRestaurant
{
    public static function bootBelongsToRestaurant(): void
    {
        static::addGlobalScope(new RestaurantScope);

        static::creating(function (self $model): void {
            if (empty($model->restaurant_id) && Auth::hasUser() && Auth::user()->restaurant_id !== null) {
                $model->restaurant_id = Auth::user()->restaurant_id;
            }
        });
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
