<?php

namespace App\Broadcasting;

use App\Models\User;

class KdsChannel
{
    /**
     * Kitchen staff (or the owner / a super admin) of the restaurant may watch a
     * valid station's KDS board.
     */
    public function join(User $user, int $restaurantId, string $station): bool
    {
        if (! in_array($station, ['kitchen', 'bar'], true)) {
            return false;
        }

        if ($user->hasRole('super-admin')) {
            return true;
        }

        // Same tenant, a kitchen/owner role, AND a plan that includes the KDS.
        return $user->restaurant_id === $restaurantId
            && $user->hasAnyRole(['kitchen', 'owner'])
            && $user->restaurant->hasFeature('kds');
    }
}
