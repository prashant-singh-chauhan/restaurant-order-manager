<?php

namespace Database\Factories;

use App\Models\Outlet;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Outlet>
 */
class OutletFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'restaurant_id' => Restaurant::factory(),
            'name' => fake()->unique()->streetName().' Outlet',
            'address' => fake()->address(),
            'lat' => fake()->latitude(),
            'lng' => fake()->longitude(),
            'hours' => [
                'mon' => ['09:00', '23:00'],
                'sun' => ['10:00', '23:00'],
            ],
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    /**
     * Attach the outlet to an existing restaurant.
     */
    public function forRestaurant(Restaurant $restaurant): static
    {
        return $this->state(fn (array $attributes) => ['restaurant_id' => $restaurant->id]);
    }
}
