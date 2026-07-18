<?php

namespace Database\Factories;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'restaurant_id' => Restaurant::factory(),
            'plan_id' => Plan::factory(),
            'gateway' => 'stripe',
            'gateway_sub_id' => 'sub_'.fake()->unique()->bothify('##############'),
            'status' => SubscriptionStatus::Active,
            'current_period_end' => now()->addMonth(),
        ];
    }

    public function forRestaurant(Restaurant $restaurant): static
    {
        return $this->state(fn (array $attributes) => [
            'restaurant_id' => $restaurant->id,
            'plan_id' => $restaurant->plan_id ?? Plan::factory(),
        ]);
    }

    public function status(SubscriptionStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
            'canceled_at' => $status === SubscriptionStatus::Canceled ? now() : null,
        ]);
    }
}
