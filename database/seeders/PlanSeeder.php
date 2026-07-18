<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    /**
     * Starter / Pro / Enterprise tiers (spec §11). Prices are in minor units
     * (paise). `limits` gate Phase 9 enforcement; `features` gate route/channel
     * access. Both are seeded now so Phase 1 can reference plan_id immediately.
     */
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Starter',
                'slug' => 'starter',
                'price_monthly' => 0,
                'limits' => ['tables' => 10, 'outlets' => 1, 'staff' => 4, 'ai_credits' => 0, 'whatsapp' => 0],
                'features' => ['kds' => false, 'loyalty' => false, 'ai' => false],
            ],
            [
                'name' => 'Pro',
                'slug' => 'pro',
                'price_monthly' => 199900,
                'limits' => ['tables' => 50, 'outlets' => 2, 'staff' => 15, 'ai_credits' => 500, 'whatsapp' => 1000],
                'features' => ['kds' => true, 'loyalty' => true, 'ai' => true],
            ],
            [
                'name' => 'Enterprise',
                'slug' => 'enterprise',
                'price_monthly' => 499900,
                'limits' => ['tables' => null, 'outlets' => null, 'staff' => null, 'ai_credits' => 5000, 'whatsapp' => 10000],
                'features' => ['kds' => true, 'loyalty' => true, 'ai' => true, 'custom_domain' => true],
            ],
        ];

        foreach ($plans as $plan) {
            Plan::updateOrCreate(['slug' => $plan['slug']], $plan);
        }
    }
}
