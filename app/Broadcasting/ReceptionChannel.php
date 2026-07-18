<?php

namespace App\Broadcasting;

use App\Models\User;

class ReceptionChannel
{
    /**
     * Front-of-house staff of the restaurant (or a super admin) may watch its
     * reception board.
     */
    public function join(User $user, int $restaurantId): bool
    {
        return $user->hasRole('super-admin')
            || ($user->restaurant_id === $restaurantId && $user->hasAnyRole(['owner', 'receptionist']));
    }
}
