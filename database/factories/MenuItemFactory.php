<?php

namespace Database\Factories;

use App\Models\MenuCategory;
use App\Models\MenuItem;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MenuItem>
 */
class MenuItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'category_id' => MenuCategory::factory(),
            // Resolved after category_id so the item shares its category's tenant.
            'restaurant_id' => fn (array $attributes) => MenuCategory::withoutGlobalScopes()
                ->findOrFail($attributes['category_id'])->restaurant_id,
            'name' => ['en' => Str::title($name)],
            'description' => null,
            'price' => fake()->randomFloat(2, 60, 600),
            'veg_flag' => fake()->boolean(60),
            'prep_minutes' => fake()->numberBetween(5, 30),
            'is_available' => true,
            'sort_order' => 0,
        ];
    }

    public function forCategory(MenuCategory $category): static
    {
        return $this->state(fn (array $attributes) => [
            'category_id' => $category->id,
            'restaurant_id' => $category->restaurant_id,
        ]);
    }

    public function unavailable(): static
    {
        return $this->state(fn (array $attributes) => ['is_available' => false]);
    }
}
