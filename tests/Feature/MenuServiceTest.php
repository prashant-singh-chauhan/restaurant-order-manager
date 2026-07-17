<?php

use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Services\MenuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * @return array{0: Restaurant, 1: MenuCategory, 2: MenuItem}
 */
function seedSmallMenu(): array
{
    $restaurant = Restaurant::factory()->create(['default_locale' => 'en']);
    $category = MenuCategory::factory()->forRestaurant($restaurant)->create([
        'name' => ['en' => 'Starters', 'hi' => 'स्टार्टर'],
    ]);
    $item = MenuItem::factory()->forCategory($category)->create([
        'name' => ['en' => 'Paneer Tikka'],
        'price' => 200,
    ]);

    return [$restaurant, $category, $item];
}

it('builds a read model of categories and items', function () {
    [$restaurant] = seedSmallMenu();

    $menu = app(MenuService::class)->forRestaurant($restaurant, 'en');

    expect($menu['categories'])->toHaveCount(1)
        ->and($menu['categories'][0]['name'])->toBe('Starters')
        ->and($menu['categories'][0]['items'][0]['name'])->toBe('Paneer Tikka')
        ->and($menu['categories'][0]['items'][0]['price'])->toBe('200.00');
});

it('rebuilds after a menu write invalidates the cache', function () {
    [$restaurant, , $item] = seedSmallMenu();
    $service = app(MenuService::class);

    expect($service->forRestaurant($restaurant, 'en')['categories'][0]['items'][0]['price'])->toBe('200.00');

    $item->update(['price' => 999]); // InvalidatesMenuCache bumps the version

    expect($service->forRestaurant($restaurant, 'en')['categories'][0]['items'][0]['price'])->toBe('999.00');
});

it('serves cached data when the DB changes without a model event', function () {
    [$restaurant, , $item] = seedSmallMenu();
    $service = app(MenuService::class);

    $service->forRestaurant($restaurant, 'en'); // warm the cache

    // Raw update bypasses model events, so the menu version is NOT bumped.
    DB::table('menu_items')->where('id', $item->id)->update(['price' => 555]);

    expect($service->forRestaurant($restaurant, 'en')['categories'][0]['items'][0]['price'])->toBe('200.00');

    $service->invalidateFor($restaurant->id);

    expect($service->forRestaurant($restaurant, 'en')['categories'][0]['items'][0]['price'])->toBe('555.00');
});

it('keys the cache by locale and translates each', function () {
    [$restaurant] = seedSmallMenu();
    $service = app(MenuService::class);

    expect($service->forRestaurant($restaurant, 'en')['categories'][0]['name'])->toBe('Starters')
        ->and($service->forRestaurant($restaurant, 'hi')['categories'][0]['name'])->toBe('स्टार्टर');
});

it('filters categories by daypart', function () {
    $restaurant = Restaurant::factory()->create();
    MenuCategory::factory()->forRestaurant($restaurant)->create([
        'name' => ['en' => 'Breakfast'],
        'daypart' => ['breakfast' => ['07:00', '11:00']],
    ]);
    MenuCategory::factory()->forRestaurant($restaurant)->create([
        'name' => ['en' => 'All Day'],
        'daypart' => null,
    ]);

    $names = collect(app(MenuService::class)->forRestaurant($restaurant, 'en', 'lunch')['categories'])
        ->pluck('name');

    expect($names)->toContain('All Day')->not->toContain('Breakfast');
});

it('keeps the etag stable until the menu changes', function () {
    [$restaurant, , $item] = seedSmallMenu();
    $service = app(MenuService::class);

    $etag = $service->etag($restaurant, 'en');

    expect($service->etag($restaurant, 'en'))->toBe($etag);

    $item->update(['is_available' => false]);

    expect($service->etag($restaurant, 'en'))->not->toBe($etag);
});
