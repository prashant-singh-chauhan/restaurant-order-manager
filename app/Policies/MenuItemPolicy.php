<?php

namespace App\Policies;

use App\Models\MenuItem;
use App\Models\User;

class MenuItemPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        return $user->hasRole('super-admin') ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->restaurant_id !== null;
    }

    public function view(User $user, MenuItem $item): bool
    {
        return $user->restaurant_id === $item->restaurant_id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('owner');
    }

    public function update(User $user, MenuItem $item): bool
    {
        return $user->restaurant_id === $item->restaurant_id && $user->hasRole('owner');
    }

    public function delete(User $user, MenuItem $item): bool
    {
        return $user->restaurant_id === $item->restaurant_id && $user->hasRole('owner');
    }
}
