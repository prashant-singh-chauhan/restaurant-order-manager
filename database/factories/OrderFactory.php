<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Enums\PlacedByType;
use App\Models\Order;
use App\Models\TableSession;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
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
            'round_no' => 1,
            'status' => OrderStatus::Placed,
            'placed_by_type' => PlacedByType::Guest,
            'subtotal' => 0,
            'idempotency_key' => (string) Str::uuid(),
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
