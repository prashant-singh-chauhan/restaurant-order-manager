<?php

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->word();

        return [
            'name' => Str::title($name),
            'slug' => Str::slug($name),
            'price_monthly' => fake()->randomElement([0, 99900, 299900]),
            'limits' => [
                'tables' => 10,
                'outlets' => 1,
                'staff' => 5,
                'ai_credits' => 100,
                'whatsapp' => 0,
            ],
            'features' => ['kds' => true],
            'is_active' => true,
        ];
    }
}
