<?php

namespace Database\Factories;

use App\Models\Review;
use App\Models\TableSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'session_id' => TableSession::factory(),
            'restaurant_id' => fn (array $attributes) => TableSession::withoutGlobalScopes()
                ->findOrFail($attributes['session_id'])->restaurant_id,
            'item_id' => null,
            'rating' => fake()->numberBetween(1, 5),
            'comment' => fake()->optional()->sentence(),
            'is_public' => true,
        ];
    }

    public function forSession(TableSession $session): static
    {
        return $this->state(fn (array $attributes) => [
            'session_id' => $session->id,
            'restaurant_id' => $session->restaurant_id,
        ]);
    }
}
