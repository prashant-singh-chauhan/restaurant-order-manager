<?php

namespace Database\Factories;

use App\Models\ItemVariant;
use App\Models\MenuItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ItemVariant>
 */
class ItemVariantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'item_id' => MenuItem::factory(),
            'restaurant_id' => fn (array $attributes) => MenuItem::withoutGlobalScopes()
                ->findOrFail($attributes['item_id'])->restaurant_id,
            'name' => fake()->randomElement(['Half', 'Full', 'Regular', 'Large']),
            'price_delta' => fake()->randomElement([0, 50, 100, 150]),
            'sort_order' => 0,
        ];
    }

    public function forItem(MenuItem $item): static
    {
        return $this->state(fn (array $attributes) => [
            'item_id' => $item->id,
            'restaurant_id' => $item->restaurant_id,
        ]);
    }
}
