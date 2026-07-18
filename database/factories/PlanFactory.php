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
            // Generous by default so tests that don't care about limits aren't
            // tripped; limit tests set an explicit small-limit plan.
            'limits' => [
                'tables' => 50,
                'outlets' => 5,
                'staff' => 25,
                'ai_credits' => 500,
                'whatsapp' => 1000,
            ],
            // AI is a premium add-on, so it is opt-in even in the generous default
            // (a factory plan won't trigger background AI on unrelated tests).
            'features' => ['kds' => true, 'loyalty' => true, 'ai' => false],
            'is_active' => true,
        ];
    }

    /**
     * The free tier: tight limits and no premium features.
     */
    public function starter(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => 'Starter',
            'limits' => ['tables' => 10, 'outlets' => 1, 'staff' => 3, 'ai_credits' => 0, 'whatsapp' => 0],
            'features' => ['kds' => false, 'loyalty' => false, 'ai' => false],
        ]);
    }
}
