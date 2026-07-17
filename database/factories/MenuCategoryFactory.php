<?php

namespace Database\Factories;

use App\Enums\Station;
use App\Models\MenuCategory;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MenuCategory>
 */
class MenuCategoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'restaurant_id' => Restaurant::factory(),
            'name' => ['en' => Str::title($name)],
            'station' => Station::Kitchen,
            'daypart' => null,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function forRestaurant(Restaurant $restaurant): static
    {
        return $this->state(fn (array $attributes) => ['restaurant_id' => $restaurant->id]);
    }
}
