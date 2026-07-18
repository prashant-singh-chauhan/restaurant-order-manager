<?php

namespace Database\Factories;

use App\Enums\CouponType;
use App\Models\Coupon;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Coupon>
 */
class CouponFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'restaurant_id' => Restaurant::factory(),
            'code' => strtoupper(fake()->unique()->bothify('SAVE##')),
            'type' => CouponType::Percent,
            'value' => 10,
            'min_order' => 0,
            'max_discount' => null,
            'usage_limit' => null,
            'used_count' => 0,
            'first_visit_only' => false,
            'is_active' => true,
        ];
    }

    public function forRestaurant(Restaurant $restaurant): static
    {
        return $this->state(fn (array $attributes) => ['restaurant_id' => $restaurant->id]);
    }

    public function flat(string $amount): static
    {
        return $this->state(fn (array $attributes) => ['type' => CouponType::Flat, 'value' => $amount]);
    }
}
