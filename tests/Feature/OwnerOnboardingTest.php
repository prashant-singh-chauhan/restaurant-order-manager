<?php

use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

it('shows the onboarding page to an owner and blocks other roles', function () {
    $restaurant = Restaurant::factory()->create();
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();
    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create();

    $this->actingAs($owner)->get('/onboarding')->assertOk()->assertSee('Set up your restaurant');
    $this->actingAs($waiter)->get('/onboarding')->assertForbidden();
});

it('walks through the wizard and persists profile, outlet, and hours', function () {
    $restaurant = Restaurant::factory()->create(['name' => 'Old Name', 'settings' => []]);
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();

    $this->actingAs($owner);

    Livewire::test('owner-onboarding')
        ->assertSet('step', 1)
        ->set('name', 'New Bistro')
        ->set('serviceChargePct', '5')
        ->call('next')
        ->assertSet('step', 2)
        ->set('outletName', 'Downtown')
        ->call('next')
        ->assertSet('step', 3)
        ->call('finish')
        ->assertRedirect(route('dashboard.owner'));

    $restaurant->refresh();

    expect($restaurant->name)->toBe('New Bistro')
        ->and((string) $restaurant->service_charge_pct)->toBe('5.00')
        ->and(data_get($restaurant->settings, 'onboarding_completed_at'))->not->toBeNull();

    $outlet = $restaurant->outlets()->withoutGlobalScopes()->first();

    expect($outlet->name)->toBe('Downtown')
        ->and($outlet->hours)->toHaveKey('mon');
});

it('will not advance past an invalid profile step', function () {
    $restaurant = Restaurant::factory()->create();
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();

    $this->actingAs($owner);

    Livewire::test('owner-onboarding')
        ->set('name', '')
        ->call('next')
        ->assertHasErrors('name')
        ->assertSet('step', 1);
});
