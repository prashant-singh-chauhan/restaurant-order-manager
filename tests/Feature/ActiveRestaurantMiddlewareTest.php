<?php

use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    Route::middleware(['auth', 'active.restaurant'])
        ->get('/test/guarded', fn () => 'ok');
});

it('allows active staff of an active restaurant', function () {
    $restaurant = Restaurant::factory()->create(['is_active' => true]);
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();

    $this->actingAs($owner)->get('/test/guarded')->assertOk();
});

it('blocks staff of a suspended restaurant', function () {
    $restaurant = Restaurant::factory()->inactive()->create();
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();

    $this->actingAs($owner)->get('/test/guarded')->assertForbidden();
});

it('blocks a deactivated user even if their restaurant is active', function () {
    $restaurant = Restaurant::factory()->create(['is_active' => true]);
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create(['is_active' => false]);

    $this->actingAs($owner)->get('/test/guarded')->assertForbidden();
});

it('lets a super admin through — they hold the kill switch', function () {
    $superAdmin = User::factory()->role('super-admin')->create();

    $this->actingAs($superAdmin)->get('/test/guarded')->assertOk();
});
