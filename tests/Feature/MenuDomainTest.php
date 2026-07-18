<?php

use App\Models\ItemAddon;
use App\Models\ItemVariant;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('scopes menu items and categories to the tenant', function () {
    $restaurantA = Restaurant::factory()->create();
    $restaurantB = Restaurant::factory()->create();
    $categoryA = MenuCategory::factory()->forRestaurant($restaurantA)->create();
    $itemA = MenuItem::factory()->forCategory($categoryA)->create();
    $categoryB = MenuCategory::factory()->forRestaurant($restaurantB)->create();
    $itemB = MenuItem::factory()->forCategory($categoryB)->create();

    $this->actingAs(User::factory()->forRestaurant($restaurantA)->create());

    expect(MenuItem::pluck('id')->all())->toBe([$itemA->id])
        ->and(MenuItem::find($itemB->id))->toBeNull()
        ->and(MenuCategory::pluck('id')->all())->toBe([$categoryA->id]);
});

it('scopes variants and add-ons to the tenant', function () {
    $restaurantA = Restaurant::factory()->create();
    $restaurantB = Restaurant::factory()->create();
    $itemB = MenuItem::factory()
        ->forCategory(MenuCategory::factory()->forRestaurant($restaurantB)->create())
        ->create();
    $variantB = ItemVariant::factory()->forItem($itemB)->create();
    $addonB = ItemAddon::factory()->forItem($itemB)->create();

    $this->actingAs(User::factory()->forRestaurant($restaurantA)->create());

    expect(ItemVariant::find($variantB->id))->toBeNull()
        ->and(ItemAddon::find($addonB->id))->toBeNull();
});

it('computes priceFor as base price plus the variant delta', function () {
    $item = MenuItem::factory()
        ->forCategory(MenuCategory::factory()->create())
        ->create(['price' => 200]);
    $variant = ItemVariant::factory()->forItem($item)->create(['price_delta' => 120]);

    expect($item->priceFor())->toBe('200.00')
        ->and($item->priceFor($variant))->toBe('320.00');
});

it('falls back to the default locale when a translation is missing', function () {
    $restaurant = Restaurant::factory()->create(['default_locale' => 'en']);
    $item = MenuItem::factory()
        ->forCategory(MenuCategory::factory()->forRestaurant($restaurant)->create())
        ->create(['name' => ['en' => 'Butter Chicken']]); // no 'hi'

    expect($item->translate('name', 'hi'))->toBe('Butter Chicken')
        ->and($item->translate('name', 'en'))->toBe('Butter Chicken');
});

it('populates the generated name_en search column from the name json', function () {
    $item = MenuItem::factory()
        ->forCategory(MenuCategory::factory()->create())
        ->create(['name' => ['en' => 'Paneer Tikka', 'hi' => 'पनीर टिक्का']]);

    expect($item->fresh()->name_en)->toBe('Paneer Tikka');
});

it('seeds a realistic demo menu', function () {
    $this->seed();

    // Floors, not exact counts — the demo menu is hand-maintained and grows.
    expect(MenuCategory::count())->toBeGreaterThanOrEqual(6)
        ->and(MenuItem::count())->toBeGreaterThanOrEqual(20)
        ->and(ItemVariant::count())->toBeGreaterThanOrEqual(5)
        ->and(ItemAddon::count())->toBeGreaterThanOrEqual(5);
});
