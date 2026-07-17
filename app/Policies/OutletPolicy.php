<?php

namespace App\Policies;

use App\Models\Outlet;
use App\Models\User;

class OutletPolicy
{
    /**
     * Super admins operate across every tenant.
     */
    public function before(User $user, string $ability): ?bool
    {
        return $user->hasRole('super-admin') ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->restaurant_id !== null;
    }

    public function view(User $user, Outlet $outlet): bool
    {
        return $user->restaurant_id === $outlet->restaurant_id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('owner');
    }

    public function update(User $user, Outlet $outlet): bool
    {
        return $user->restaurant_id === $outlet->restaurant_id && $user->hasRole('owner');
    }

    public function delete(User $user, Outlet $outlet): bool
    {
        return $user->restaurant_id === $outlet->restaurant_id && $user->hasRole('owner');
    }
}
