<?php

namespace Database\Factories;

use App\Models\ItemAddon;
use App\Models\MenuItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ItemAddon>
 */
class ItemAddonFactory extends Factory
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
            'name' => fake()->randomElement(['Extra cheese', 'Extra spicy', 'No onion', 'Extra gravy']),
            'price' => fake()->randomElement([0, 20, 30, 50]),
            'max_qty' => fake()->numberBetween(1, 3),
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
