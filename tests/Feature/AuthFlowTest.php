<?php

use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

it('renders the login page for guests', function () {
    $this->get('/login')->assertOk()->assertSee('Staff sign in');
});

it('redirects guests from the dashboard to login', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

it('logs a staff member in with email and password', function () {
    $restaurant = Restaurant::factory()->create();
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create([
        'email' => 'owner@example.test',
    ]);

    $this->post('/login', [
        'email' => 'owner@example.test',
        'password' => 'password',
    ])->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($owner);
});

it('rejects a wrong password', function () {
    $restaurant = Restaurant::factory()->create();
    User::factory()->forRestaurant($restaurant)->role('owner')->create([
        'email' => 'owner@example.test',
    ]);

    $this->from('/login')->post('/login', [
        'email' => 'owner@example.test',
        'password' => 'wrong-password',
    ])->assertRedirect('/login')->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('refuses login for a deactivated account even with the right password', function () {
    $restaurant = Restaurant::factory()->create();
    User::factory()->forRestaurant($restaurant)->role('owner')->create([
        'email' => 'owner@example.test',
        'is_active' => false,
    ]);

    $this->from('/login')->post('/login', [
        'email' => 'owner@example.test',
        'password' => 'password',
    ])->assertRedirect('/login')->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('routes a logged-in owner to the owner dashboard', function () {
    $restaurant = Restaurant::factory()->create();
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();

    $this->actingAs($owner)->get('/dashboard')->assertRedirect(route('dashboard.owner'));
});

it('logs a staff member out', function () {
    $restaurant = Restaurant::factory()->create();
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();

    $this->actingAs($owner)->post('/logout')->assertRedirect('/');

    $this->assertGuest();
});
