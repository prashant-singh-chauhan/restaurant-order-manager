<?php

namespace App\Policies;

use App\Models\Table;
use App\Models\User;

class TablePolicy
{
    public function before(User $user, string $ability): ?bool
    {
        return $user->hasRole('super-admin') ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->restaurant_id !== null;
    }

    public function view(User $user, Table $table): bool
    {
        return $user->restaurant_id === $table->restaurant_id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('owner');
    }

    public function update(User $user, Table $table): bool
    {
        return $user->restaurant_id === $table->restaurant_id && $user->hasRole('owner');
    }

    public function delete(User $user, Table $table): bool
    {
        return $user->restaurant_id === $table->restaurant_id && $user->hasRole('owner');
    }
}
