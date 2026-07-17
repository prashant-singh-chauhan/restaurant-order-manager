<?php

namespace Database\Factories;

use App\Models\Plan;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Restaurant>
 */
class RestaurantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'plan_id' => Plan::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1000, 9999),
            'custom_domain' => null,
            'gstin' => strtoupper(fake()->regexify('[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9]{1}Z[0-9]{1}')),
            'tax_mode' => 'gst',
            'currency' => 'INR',
            'timezone' => 'Asia/Kolkata',
            'enabled_locales' => ['en', 'hi'],
            'default_locale' => 'en',
            'service_charge_pct' => fake()->randomElement([0, 5, 10]),
            'settings' => [],
            'is_active' => true,
        ];
    }

    /**
     * A restaurant disabled by the platform (super-admin kill switch).
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
