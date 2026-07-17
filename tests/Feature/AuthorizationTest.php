<?php

use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

it('denies viewing another tenant\'s restaurant but allows its own', function () {
    $restaurantA = Restaurant::factory()->create();
    $restaurantB = Restaurant::factory()->create();
    $ownerA = User::factory()->forRestaurant($restaurantA)->role('owner')->create();

    expect($ownerA->can('view', $restaurantB))->toBeFalse()
        ->and($ownerA->can('view', $restaurantA))->toBeTrue();
});

it('returns 403 when staff hit another tenant\'s restaurant route with a valid UUID', function () {
    Route::middleware(['web', 'auth'])
        ->get('/test/restaurants/{restaurant}', fn (Restaurant $restaurant) => 'ok')
        ->middleware('can:view,restaurant');

    $restaurantA = Restaurant::factory()->create();
    $restaurantB = Restaurant::factory()->create();
    $ownerA = User::factory()->forRestaurant($restaurantA)->role('owner')->create();

    // Restaurant is the tenant root (no global scope), so B resolves and the
    // policy is what denies the request.
    $this->actingAs($ownerA)
        ->get("/test/restaurants/{$restaurantB->uuid}")
        ->assertForbidden();
});

it('hides another tenant\'s scoped outlet as 404 before the policy runs', function () {
    Route::middleware(['web', 'auth'])
        ->get('/test/outlets/{outlet}', fn (Outlet $outlet) => 'ok')
        ->middleware('can:view,outlet');

    $restaurantA = Restaurant::factory()->create();
    $restaurantB = Restaurant::factory()->create();
    $outletB = Outlet::factory()->forRestaurant($restaurantB)->create();
    $ownerA = User::factory()->forRestaurant($restaurantA)->role('owner')->create();

    // Defense in depth: the tenant scope removes B's outlet from the binding
    // query, so A never learns it exists — 404, not 403.
    $this->actingAs($ownerA)
        ->get("/test/outlets/{$outletB->uuid}")
        ->assertNotFound();
});

it('gates outlet mutations by role within the tenant', function () {
    $restaurant = Restaurant::factory()->create();
    $outlet = Outlet::factory()->forRestaurant($restaurant)->create();
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();
    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create();

    expect($owner->can('update', $outlet))->toBeTrue()
        ->and($waiter->can('update', $outlet))->toBeFalse()
        ->and($waiter->can('view', $outlet))->toBeTrue();
});

it('forbids an owner from deleting their own account but allows other staff', function () {
    $restaurant = Restaurant::factory()->create();
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();
    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create();

    expect($owner->can('delete', $owner))->toBeFalse()
        ->and($owner->can('delete', $waiter))->toBeTrue();
});

it('lets a super admin act across tenants', function () {
    $restaurantB = Restaurant::factory()->create();
    $outletB = Outlet::factory()->forRestaurant($restaurantB)->create();
    $superAdmin = User::factory()->role('super-admin')->create();

    expect($superAdmin->can('view', $restaurantB))->toBeTrue()
        ->and($superAdmin->can('update', $outletB))->toBeTrue();
});
