<?php

namespace Database\Seeders;

use App\Enums\Station;
use App\Models\ItemAddon;
use App\Models\ItemVariant;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Restaurant;
use Illuminate\Database\Seeder;

class MenuSeeder extends Seeder
{
    /**
     * A realistic Indian menu for the demo restaurant. Some items carry a `hi`
     * translation and some do not — the missing ones exercise the i18n fallback
     * to the restaurant's default locale.
     */
    public function run(): void
    {
        $restaurant = Restaurant::where('slug', 'dinesync-demo')->first();

        if (! $restaurant) {
            return;
        }

        $menu = [
            [
                'name' => ['en' => 'Starters', 'hi' => 'स्टार्टर'],
                'station' => Station::Kitchen,
                'items' => [
                    ['name' => ['en' => 'Paneer Tikka', 'hi' => 'पनीर टिक्का'], 'price' => 260, 'veg' => true, 'variants' => ['Half' => 0, 'Full' => 120]],
                    ['name' => ['en' => 'Chicken 65'], 'price' => 290, 'veg' => false],
                    ['name' => ['en' => 'Veg Spring Roll', 'hi' => 'वेज स्प्रिंग रोल'], 'price' => 180, 'veg' => true],
                    ['name' => ['en' => 'Tandoori Wings'], 'price' => 320, 'veg' => false, 'addons' => ['Extra spicy' => 0, 'Mint chutney' => 20]],
                ],
            ],
            [
                'name' => ['en' => 'Main Course', 'hi' => 'मुख्य पकवान'],
                'station' => Station::Kitchen,
                'items' => [
                    ['name' => ['en' => 'Butter Chicken', 'hi' => 'बटर चिकन'], 'price' => 380, 'veg' => false, 'addons' => ['Extra gravy' => 40]],
                    ['name' => ['en' => 'Paneer Butter Masala', 'hi' => 'पनीर बटर मसाला'], 'price' => 340, 'veg' => true],
                    ['name' => ['en' => 'Dal Makhani'], 'price' => 260, 'veg' => true],
                    ['name' => ['en' => 'Kadai Mushroom'], 'price' => 300, 'veg' => true],
                ],
            ],
            [
                'name' => ['en' => 'Breads', 'hi' => 'रोटी'],
                'station' => Station::Kitchen,
                'items' => [
                    ['name' => ['en' => 'Butter Naan', 'hi' => 'बटर नान'], 'price' => 60, 'veg' => true],
                    ['name' => ['en' => 'Garlic Naan'], 'price' => 80, 'veg' => true],
                    ['name' => ['en' => 'Tandoori Roti'], 'price' => 40, 'veg' => true],
                    ['name' => ['en' => 'Laccha Paratha'], 'price' => 70, 'veg' => true],
                ],
            ],
            [
                'name' => ['en' => 'Rice & Biryani', 'hi' => 'चावल और बिरयानी'],
                'station' => Station::Kitchen,
                'items' => [
                    ['name' => ['en' => 'Chicken Biryani', 'hi' => 'चिकन बिरयानी'], 'price' => 320, 'veg' => false, 'variants' => ['Half' => 0, 'Full' => 140], 'addons' => ['Raita' => 30, 'Extra egg' => 25]],
                    ['name' => ['en' => 'Veg Biryani', 'hi' => 'वेज बिरयानी'], 'price' => 260, 'veg' => true, 'variants' => ['Half' => 0, 'Full' => 110]],
                    ['name' => ['en' => 'Jeera Rice'], 'price' => 150, 'veg' => true],
                ],
            ],
            [
                'name' => ['en' => 'Desserts', 'hi' => 'मिठाई'],
                'station' => Station::Kitchen,
                'items' => [
                    ['name' => ['en' => 'Gulab Jamun', 'hi' => 'गुलाब जामुन'], 'price' => 120, 'veg' => true],
                    ['name' => ['en' => 'Rasmalai'], 'price' => 140, 'veg' => true],
                    ['name' => ['en' => 'Ice Cream'], 'price' => 90, 'veg' => true],
                ],
            ],
            [
                'name' => ['en' => 'Beverages', 'hi' => 'पेय'],
                'station' => Station::Bar,
                'items' => [
                    ['name' => ['en' => 'Masala Chai', 'hi' => 'मसाला चाय'], 'price' => 40, 'veg' => true],
                    ['name' => ['en' => 'Sweet Lassi', 'hi' => 'मीठी लस्सी'], 'price' => 80, 'veg' => true, 'variants' => ['Regular' => 0, 'Large' => 40]],
                    ['name' => ['en' => 'Fresh Lime Soda'], 'price' => 70, 'veg' => true],
                    ['name' => ['en' => 'Cold Coffee'], 'price' => 110, 'veg' => true],
                ],
            ],
        ];

        foreach ($menu as $categoryIndex => $categoryData) {
            $category = MenuCategory::create([
                'restaurant_id' => $restaurant->id,
                'name' => $categoryData['name'],
                'station' => $categoryData['station'],
                'sort_order' => $categoryIndex,
                'is_active' => true,
            ]);

            foreach ($categoryData['items'] as $itemIndex => $itemData) {
                $item = MenuItem::create([
                    'restaurant_id' => $restaurant->id,
                    'category_id' => $category->id,
                    'name' => $itemData['name'],
                    'price' => $itemData['price'],
                    'veg_flag' => $itemData['veg'],
                    'prep_minutes' => $categoryData['station'] === Station::Bar ? 5 : 15,
                    'sort_order' => $itemIndex,
                    'is_available' => true,
                ]);

                foreach ($itemData['variants'] ?? [] as $variantName => $delta) {
                    ItemVariant::create([
                        'restaurant_id' => $restaurant->id,
                        'item_id' => $item->id,
                        'name' => $variantName,
                        'price_delta' => $delta,
                    ]);
                }

                foreach ($itemData['addons'] ?? [] as $addonName => $price) {
                    ItemAddon::create([
                        'restaurant_id' => $restaurant->id,
                        'item_id' => $item->id,
                        'name' => $addonName,
                        'price' => $price,
                    ]);
                }
            }
        }
    }
}
