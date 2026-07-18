<?php

namespace Database\Seeders;

use App\Models\Outlet;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoRestaurantSeeder extends Seeder
{
    /**
     * One demo restaurant, one outlet, and five staff — one per role. The
     * super admin sits outside any tenant (restaurant_id = null); owner and
     * receptionist log in with a password; waiter and kitchen log in with a PIN.
     */
    public function run(): void
    {
        $plan = Plan::where('slug', 'pro')->first() ?? Plan::factory()->create(['slug' => 'pro']);

        $restaurant = Restaurant::factory()->create([
            'plan_id' => $plan->id,
            'name' => 'DineSync Demo',
            'slug' => 'dinesync-demo',
            'service_charge_pct' => 10, // so the demo bill shows a service charge line
        ]);

        $outlet = Outlet::factory()->create([
            'restaurant_id' => $restaurant->id,
            'name' => 'Main Outlet',
        ]);

        // Platform super admin — no restaurant.
        User::factory()->role('super-admin')->create([
            'name' => 'Platform Admin',
            'email' => 'admin@dinesync.test',
        ]);

        // Password-login staff; managers also carry a PIN for void/discount overrides.
        User::factory()->forRestaurant($restaurant)->role('owner')->withPin('9999')->create([
            'name' => 'Demo Owner',
            'email' => 'owner@dinesync.test',
            'outlet_id' => $outlet->id,
        ]);

        User::factory()->forRestaurant($restaurant)->role('receptionist')->withPin('8888')->create([
            'name' => 'Demo Receptionist',
            'email' => 'reception@dinesync.test',
            'outlet_id' => $outlet->id,
        ]);

        // PIN-login staff.
        User::factory()->forRestaurant($restaurant)->role('waiter')->withPin('1111')->create([
            'name' => 'Demo Waiter',
            'email' => 'waiter@dinesync.test',
            'outlet_id' => $outlet->id,
            'zone' => 'A',
        ]);

        User::factory()->forRestaurant($restaurant)->role('kitchen')->withPin('2222')->create([
            'name' => 'Demo Kitchen',
            'email' => 'kitchen@dinesync.test',
            'outlet_id' => $outlet->id,
        ]);
    }
}
