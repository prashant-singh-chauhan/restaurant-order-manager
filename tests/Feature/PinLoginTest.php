<?php

use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

it('renders the PIN login page for guests', function () {
    $this->get('/pin')->assertOk()->assertSee('Floor sign in');
});

it('logs a waiter in with the correct restaurant and PIN', function () {
    $restaurant = Restaurant::factory()->create(['slug' => 'demo-diner']);
    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->withPin('1234')->create();

    $this->post('/pin', [
        'restaurant' => 'demo-diner',
        'pin' => '1234',
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($waiter);
});

it('rejects a wrong PIN', function () {
    $restaurant = Restaurant::factory()->create(['slug' => 'demo-diner']);
    User::factory()->forRestaurant($restaurant)->role('waiter')->withPin('1234')->create();

    $this->from('/pin')->post('/pin', [
        'restaurant' => 'demo-diner',
        'pin' => '9999',
    ])->assertRedirect('/pin')->assertSessionHasErrors('pin');

    $this->assertGuest();
});

it('does not authenticate a PIN from another restaurant', function () {
    $restaurantA = Restaurant::factory()->create(['slug' => 'diner-a']);
    $restaurantB = Restaurant::factory()->create(['slug' => 'diner-b']);
    User::factory()->forRestaurant($restaurantA)->role('waiter')->withPin('1234')->create();

    $this->from('/pin')->post('/pin', [
        'restaurant' => 'diner-b',
        'pin' => '1234',
    ])->assertRedirect('/pin')->assertSessionHasErrors('pin');

    $this->assertGuest();
});

it('throttles repeated PIN attempts', function () {
    $restaurant = Restaurant::factory()->create(['slug' => 'demo-diner']);
    User::factory()->forRestaurant($restaurant)->role('waiter')->withPin('1234')->create();

    // The pin-login limiter allows 5/min per restaurant+PIN; the 6th is blocked.
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->post('/pin', ['restaurant' => 'demo-diner', 'pin' => '9999'])
            ->assertStatus(302);
    }

    $this->post('/pin', ['restaurant' => 'demo-diner', 'pin' => '9999'])
        ->assertStatus(429);
});
