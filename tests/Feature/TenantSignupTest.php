<?php

use App\Actions\CreateTenant;
use App\Models\ActivityLog;
use App\Models\Outlet;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Plan::factory()->starter()->create(['slug' => 'starter']);
});

it('creates a whole tenant — restaurant, outlet and owner with the owner role', function () {
    [$restaurant, $owner] = app(CreateTenant::class)->handle('Spice Villa', 'Asha', 'asha@spice.test', 'password123');

    expect($restaurant->name)->toBe('Spice Villa')
        ->and($restaurant->slug)->toBe('spice-villa')
        ->and(Outlet::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->count())->toBe(1)
        ->and($owner->restaurant_id)->toBe($restaurant->id)
        ->and($owner->hasRole('owner'))->toBeTrue();
});

it('gives each tenant a unique slug', function () {
    app(CreateTenant::class)->handle('Cafe Mocha', 'A', 'a@m.test', 'password123');
    [$second] = app(CreateTenant::class)->handle('Cafe Mocha', 'B', 'b@m.test', 'password123');

    expect($second->slug)->toBe('cafe-mocha-2');
});

it('lets a restaurant self-register on a trial and lands them on the dashboard', function () {
    $response = $this->post(route('register'), [
        'restaurant_name' => 'Tandoor House',
        'name' => 'Rahul',
        'email' => 'rahul@tandoor.test',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    // Redirected to their own subdomain's dashboard (port/domain vary by env).
    expect($response->headers->get('Location'))
        ->toContain('tandoor-house.'.config('app.tenant_domain'))
        ->toContain('/dashboard');

    $owner = User::where('email', 'rahul@tandoor.test')->first();

    expect($owner)->not->toBeNull()
        ->and($owner->hasRole('owner'))->toBeTrue()
        ->and($owner->restaurant->trial_ends_at)->not->toBeNull();

    $this->assertAuthenticatedAs($owner);
});

it('rejects signup with a duplicate email', function () {
    User::factory()->create(['email' => 'taken@x.test']);

    $this->from(route('register'))->post(route('register'), [
        'restaurant_name' => 'X', 'name' => 'Y', 'email' => 'taken@x.test',
        'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertSessionHasErrors('email');

    expect(Restaurant::where('name', 'X')->exists())->toBeFalse();
});

it('lets a super admin add a tenant from the console, audited', function () {
    $admin = User::factory()->role('super-admin')->create();

    Livewire::actingAs($admin)->test('platform-console')
        ->set('newRestaurantName', 'Console Cafe')
        ->set('newOwnerName', 'Owner')
        ->set('newOwnerEmail', 'owner@console.test')
        ->set('newOwnerPassword', 'password123')
        ->call('createTenant')
        ->assertHasNoErrors();

    $restaurant = Restaurant::where('name', 'Console Cafe')->first();

    expect($restaurant)->not->toBeNull()
        ->and(User::where('email', 'owner@console.test')->first()->hasRole('owner'))->toBeTrue()
        ->and(ActivityLog::withoutGlobalScopes()->where('action', 'tenant.created')->where('subject_id', $restaurant->id)->count())->toBe(1);
});

it('blocks a non-super-admin from the console', function () {
    $owner = User::factory()->forRestaurant(Restaurant::factory()->create())->role('owner')->create();

    Livewire::actingAs($owner)->test('platform-console')->assertForbidden();
});
