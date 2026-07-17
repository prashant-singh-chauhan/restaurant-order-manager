<?php

use App\Models\Outlet;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('scopes tenant models to the authenticated user\'s restaurant', function () {
    $restaurantA = Restaurant::factory()->create();
    $restaurantB = Restaurant::factory()->create();
    $outletA = Outlet::factory()->forRestaurant($restaurantA)->create();
    $outletB = Outlet::factory()->forRestaurant($restaurantB)->create();

    $this->actingAs(User::factory()->forRestaurant($restaurantA)->create());

    $visible = Outlet::all();

    expect($visible)->toHaveCount(1)
        ->and($visible->first()->is($outletA))->toBeTrue()
        ->and(Outlet::find($outletB->id))->toBeNull();
});

it('auto-fills restaurant_id from the authenticated user on create', function () {
    $restaurant = Restaurant::factory()->create();
    $this->actingAs(User::factory()->forRestaurant($restaurant)->create());

    $outlet = Outlet::create(['name' => 'Auto-Filled Outlet']);

    expect($outlet->restaurant_id)->toBe($restaurant->id);
});

it('does not scope queries for a super admin with no restaurant', function () {
    Outlet::factory()->count(3)->create();

    $this->actingAs(User::factory()->create(['restaurant_id' => null]));

    expect(Outlet::count())->toBe(3);
});

it('scopes the users table so staff cannot enumerate other tenants', function () {
    $restaurantA = Restaurant::factory()->create();
    $restaurantB = Restaurant::factory()->create();
    $ownerA = User::factory()->forRestaurant($restaurantA)->create();
    $ownerB = User::factory()->forRestaurant($restaurantB)->create();

    $this->actingAs($ownerA);

    // The acting user still resolves (no lock-out), but the other tenant is invisible.
    expect(User::pluck('id')->all())->toBe([$ownerA->id])
        ->and(User::find($ownerB->id))->toBeNull();
});

it('leaves queries unscoped when no user is authenticated (console/guest context)', function () {
    Outlet::factory()->count(2)->create();

    expect(Outlet::count())->toBe(2);
});

it('seeds a demo restaurant, three plans, and five staff without error', function () {
    $this->seed();

    expect(Restaurant::count())->toBe(1)
        ->and(Plan::count())->toBe(3)
        ->and(User::count())->toBe(5)
        ->and(Outlet::count())->toBe(1)
        ->and(User::whereNull('restaurant_id')->count())->toBe(1);
});
