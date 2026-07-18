<?php

namespace Database\Factories;

use App\Enums\LoyaltyTier;
use App\Models\LoyaltyAccount;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoyaltyAccount>
 */
class LoyaltyAccountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'restaurant_id' => Restaurant::factory(),
            'phone' => fake()->unique()->numerify('98########'),
            'name' => fake()->name(),
            'points' => 0,
            'lifetime_points' => 0,
            'tier' => LoyaltyTier::Bronze,
        ];
    }

    public function forRestaurant(Restaurant $restaurant): static
    {
        return $this->state(fn (array $attributes) => ['restaurant_id' => $restaurant->id]);
    }
}
