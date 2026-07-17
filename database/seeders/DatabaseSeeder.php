<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Note: WithoutModelEvents is intentionally NOT used — model `creating`
     * events generate public UUIDs (HasPublicUuid) and auto-fill restaurant_id
     * (BelongsToRestaurant), so muting events would break seeding.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            PlanSeeder::class,
            DemoRestaurantSeeder::class,
            MenuSeeder::class,
            TableSeeder::class,
        ]);
    }
}
