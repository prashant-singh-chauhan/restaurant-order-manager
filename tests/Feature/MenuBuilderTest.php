<?php

use App\Events\MenuAvailabilityChanged;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

function ownerOf(Restaurant $restaurant): User
{
    return User::factory()->forRestaurant($restaurant)->role('owner')->create();
}

it('allows an owner to view the menu builder and blocks a waiter', function () {
    $restaurant = Restaurant::factory()->create();
    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create();

    $this->actingAs(ownerOf($restaurant))->get('/menu')->assertOk()->assertSee('Menu Builder');
    $this->actingAs($waiter)->get('/menu')->assertForbidden();
});

it('lets an owner create a category', function () {
    $restaurant = Restaurant::factory()->create();
    $this->actingAs(ownerOf($restaurant));

    Livewire::test('menu-builder')
        ->call('newCategory')
        ->set('catNameEn', 'Starters')
        ->set('catStation', 'kitchen')
        ->call('saveCategory')
        ->assertHasNoErrors();

    $category = MenuCategory::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->first();
    expect($category)->not->toBeNull()
        ->and($category->name['en'])->toBe('Starters');
});

it('lets an owner create an item with a variant and an add-on', function () {
    $restaurant = Restaurant::factory()->create();
    $category = MenuCategory::factory()->forRestaurant($restaurant)->create();
    $this->actingAs(ownerOf($restaurant));

    Livewire::test('menu-builder')
        ->call('newItem', $category->id)
        ->set('itemNameEn', 'Paneer Tikka')
        ->set('itemPrice', '260')
        ->call('addVariant')
        ->set('variants.0.name', 'Full')
        ->set('variants.0.price_delta', '120')
        ->call('addAddon')
        ->set('addons.0.name', 'Extra cheese')
        ->set('addons.0.price', '30')
        ->set('addons.0.max_qty', '2')
        ->call('saveItem')
        ->assertHasNoErrors();

    $item = MenuItem::withoutGlobalScopes()->where('name_en', 'Paneer Tikka')->first();

    expect($item)->not->toBeNull()
        ->and($item->category_id)->toBe($category->id)
        ->and($item->variants)->toHaveCount(1)
        ->and($item->addons)->toHaveCount(1)
        ->and($item->priceFor($item->variants->first()))->toBe('380.00');
});

it('validates required item fields', function () {
    $restaurant = Restaurant::factory()->create();
    $category = MenuCategory::factory()->forRestaurant($restaurant)->create();
    $this->actingAs(ownerOf($restaurant));

    Livewire::test('menu-builder')
        ->call('newItem', $category->id)
        ->set('itemNameEn', '')
        ->call('saveItem')
        ->assertHasErrors('itemNameEn');
});

it('cannot add an item to another tenant\'s category', function () {
    $restaurantA = Restaurant::factory()->create();
    $restaurantB = Restaurant::factory()->create();
    $categoryB = MenuCategory::factory()->forRestaurant($restaurantB)->create();
    $this->actingAs(ownerOf($restaurantA));

    $component = Livewire::test('menu-builder')
        ->set('itemCategoryId', $categoryB->id)
        ->set('itemNameEn', 'Sneaky')
        ->set('itemPrice', '100');

    expect(fn () => $component->call('saveItem'))->toThrow(ModelNotFoundException::class);
    expect(MenuItem::withoutGlobalScopes()->where('name_en', 'Sneaky')->exists())->toBeFalse();
});

it('toggles availability and dispatches MenuAvailabilityChanged', function () {
    Event::fake([MenuAvailabilityChanged::class]);
    $restaurant = Restaurant::factory()->create();
    $item = MenuItem::factory()
        ->forCategory(MenuCategory::factory()->forRestaurant($restaurant)->create())
        ->create(['is_available' => true]);
    $this->actingAs(ownerOf($restaurant));

    Livewire::test('menu-builder')->call('toggleAvailability', $item->id);

    expect($item->fresh()->is_available)->toBeFalse();
    Event::assertDispatched(MenuAvailabilityChanged::class);
});

it('lets an owner delete an item', function () {
    $restaurant = Restaurant::factory()->create();
    $item = MenuItem::factory()
        ->forCategory(MenuCategory::factory()->forRestaurant($restaurant)->create())
        ->create();
    $this->actingAs(ownerOf($restaurant));

    Livewire::test('menu-builder')->call('deleteItem', $item->id);

    expect(MenuItem::find($item->id))->toBeNull();
});

it('renders the guest item card with veg dot, price, and calories', function () {
    $this->blade('<x-menu.item-card :item="$item" />', ['item' => [
        'name' => 'Paneer Tikka',
        'description' => 'Grilled cottage cheese',
        'price' => '260.00',
        'veg' => true,
        'calories' => 250,
        'is_available' => true,
        'rating_avg' => '4.5',
        'rating_count' => 12,
    ]])
        ->assertSee('Paneer Tikka')
        ->assertSee('₹260.00')
        ->assertSee('250 kcal')
        ->assertSee('Add');
});

it('shows sold out on an unavailable item card', function () {
    $this->blade('<x-menu.item-card :item="$item" />', ['item' => [
        'name' => 'Butter Chicken',
        'price' => '380.00',
        'veg' => false,
        'is_available' => false,
    ]])->assertSee('Sold out');
});
