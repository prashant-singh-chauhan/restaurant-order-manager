<?php

use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

it('locks the restaurant field to the subdomain slug on the PIN page', function () {
    Restaurant::factory()->create(['slug' => 'acme', 'name' => 'Acme Diner', 'is_active' => true]);

    $this->get('http://acme.'.config('app.tenant_domain').'/pin')
        ->assertOk()
        ->assertSee('readonly', false)
        ->assertSee('value="acme"', false)
        ->assertSee('Acme Diner')
        ->assertDontSee('restaurant-slug'); // the editable placeholder is gone
});

it('keeps the restaurant field editable on the bare domain', function () {
    $this->get('http://localhost/pin')
        ->assertOk()
        ->assertSee('restaurant-slug')       // editable placeholder present
        ->assertDontSee('readonly', false);
});

it('does not lock for an unknown subdomain slug', function () {
    $this->get('http://ghost.'.config('app.tenant_domain').'/pin')
        ->assertOk()
        ->assertSee('restaurant-slug');
});

it('authenticates against the subdomain restaurant, ignoring a tampered field', function () {
    $acme = Restaurant::factory()->create(['slug' => 'acme', 'is_active' => true]);
    $waiter = User::factory()->forRestaurant($acme)->role('waiter')->withPin('1111')->create(['is_active' => true]);

    // A different tenant that a tampered field might try to target.
    Restaurant::factory()->create(['slug' => 'other', 'is_active' => true]);

    $this->post('http://acme.'.config('app.tenant_domain').'/pin', [
        'restaurant' => 'other', // tampered — must be ignored in favour of the subdomain
        'pin' => '1111',
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($waiter);
});
