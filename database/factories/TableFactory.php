<?php

namespace Database\Factories;

use App\Enums\TableStatus;
use App\Models\Outlet;
use App\Models\Table;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Table>
 */
class TableFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'outlet_id' => Outlet::factory(),
            'restaurant_id' => fn (array $attributes) => Outlet::withoutGlobalScopes()
                ->findOrFail($attributes['outlet_id'])->restaurant_id,
            'name' => 'T-'.fake()->unique()->numberBetween(1, 999),
            'zone' => fake()->randomElement(['Ground', 'Rooftop']),
            'seats' => fake()->randomElement([2, 4, 6]),
            'status' => TableStatus::Free,
            'sort_order' => 0,
        ];
    }

    public function forOutlet(Outlet $outlet): static
    {
        return $this->state(fn (array $attributes) => [
            'outlet_id' => $outlet->id,
            'restaurant_id' => $outlet->restaurant_id,
        ]);
    }
}
