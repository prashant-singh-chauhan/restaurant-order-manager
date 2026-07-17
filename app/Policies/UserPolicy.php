<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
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
        return $user->hasRole('owner');
    }

    public function view(User $user, User $model): bool
    {
        return $user->restaurant_id === $model->restaurant_id && $user->hasRole('owner');
    }

    public function create(User $user): bool
    {
        return $user->hasRole('owner');
    }

    public function update(User $user, User $model): bool
    {
        return $user->restaurant_id === $model->restaurant_id && $user->hasRole('owner');
    }

    public function delete(User $user, User $model): bool
    {
        // An owner manages staff in their own restaurant, but never themselves.
        return $user->id !== $model->id
            && $user->restaurant_id === $model->restaurant_id
            && $user->hasRole('owner');
    }
}
