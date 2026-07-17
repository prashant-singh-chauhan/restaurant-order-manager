<?php

namespace App\Policies;

use App\Models\MenuCategory;
use App\Models\User;

class MenuCategoryPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        return $user->hasRole('super-admin') ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->restaurant_id !== null;
    }

    public function view(User $user, MenuCategory $category): bool
    {
        return $user->restaurant_id === $category->restaurant_id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('owner');
    }

    public function update(User $user, MenuCategory $category): bool
    {
        return $user->restaurant_id === $category->restaurant_id && $user->hasRole('owner');
    }

    public function delete(User $user, MenuCategory $category): bool
    {
        return $user->restaurant_id === $category->restaurant_id && $user->hasRole('owner');
    }
}
