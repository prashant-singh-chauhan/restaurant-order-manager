<?php

namespace App\Actions;

use App\Models\Outlet;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a whole tenant in one transaction: the restaurant, its first outlet,
 * and the owner account (with the `owner` role). Shared by the super-admin
 * console and the public self-serve signup so the shape of a new tenant is
 * defined in exactly one place.
 */
class CreateTenant
{
    /**
     * @return array{0: Restaurant, 1: User} [restaurant, owner]
     */
    public function handle(
        string $restaurantName,
        string $ownerName,
        string $ownerEmail,
        string $ownerPassword,
        ?int $planId = null,
        bool $trial = false,
    ): array {
        return DB::transaction(function () use ($restaurantName, $ownerName, $ownerEmail, $ownerPassword, $planId, $trial): array {
            $plan = $planId !== null
                ? Plan::find($planId)
                : Plan::where('slug', 'starter')->first();

            $restaurant = Restaurant::create([
                'plan_id' => $plan?->id,
                'name' => $restaurantName,
                'slug' => $this->uniqueSlug($restaurantName),
                'service_charge_pct' => 0,
                'trial_ends_at' => $trial ? now()->addDays(14) : null,
                'is_active' => true,
            ]);

            $outlet = Outlet::create([
                'restaurant_id' => $restaurant->id,
                'name' => 'Main Outlet',
            ]);

            $owner = User::create([
                'restaurant_id' => $restaurant->id,
                'outlet_id' => $outlet->id,
                'name' => $ownerName,
                'email' => $ownerEmail,
                'password' => $ownerPassword, // hashed by the model cast
                'is_active' => true,
            ]);

            $owner->assignRole('owner');

            return [$restaurant, $owner];
        });
    }

    /**
     * A URL-safe slug unique across restaurants (the column is UNIQUE and drives
     * subdomain routing).
     */
    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'restaurant';
        $slug = $base;
        $suffix = 1;

        while (Restaurant::where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$suffix);
        }

        return $slug;
    }
}
