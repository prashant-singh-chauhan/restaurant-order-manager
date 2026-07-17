<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    /**
     * The five global roles. Tenancy is enforced by `users.restaurant_id`, so
     * roles stay global (no Spatie teams mode) — a `waiter` role cannot leak
     * across tenants because a user belongs to exactly one restaurant.
     */
    public const ROLES = ['super-admin', 'owner', 'receptionist', 'waiter', 'kitchen'];

    public function run(): void
    {
        foreach (self::ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
