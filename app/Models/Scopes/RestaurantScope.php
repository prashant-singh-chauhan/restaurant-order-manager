<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Constrains every query on a tenant model to the authenticated staff user's
 * restaurant. This is the tenancy boundary: a `waiter` at Restaurant A can
 * never read Restaurant B's rows, even with a valid UUID.
 *
 * The scope is intentionally inert when no tenant-bound user is resolved:
 *  - Super admins (`restaurant_id === null`) see every tenant — platform console.
 *  - Console/seed/guest contexts resolve tenancy elsewhere (guest sessions in
 *    Phase 4), so an unauthenticated query is left unscoped by design.
 *
 * `Auth::hasUser()` is used rather than `Auth::user()` on purpose: this scope
 * is also attached to the User model, and calling `Auth::user()` mid-resolution
 * (the session guard's own `retrieveById`) would recurse. `hasUser()` reports
 * false until the guard has finished resolving, breaking that cycle.
 */
class RestaurantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (! Auth::hasUser()) {
            return;
        }

        $restaurantId = Auth::user()->restaurant_id;

        if ($restaurantId !== null) {
            $builder->where($model->getTable().'.restaurant_id', $restaurantId);
        }
    }
}
