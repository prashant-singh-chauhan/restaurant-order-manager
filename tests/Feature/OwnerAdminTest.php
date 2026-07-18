<?php

use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

it('lets an owner create an outlet in their own restaurant', function () {
    $owner = User::factory()->forRestaurant(Restaurant::factory()->create())->role('owner')->create();
    $this->actingAs($owner);

    Livewire::test('outlet-manager')
        ->call('create')
        ->set('name', 'Riverside')
        ->set('address', '12 Marine Drive')
        ->call('save')
        ->assertHasNoErrors();

    $outlet = Outlet::withoutGlobalScopes()->where('name', 'Riverside')->first();

    expect($outlet)->not->toBeNull()
        ->and($outlet->restaurant_id)->toBe($owner->restaurant_id);
});

it('lets an owner add a waiter with a PIN and a role', function () {
    $owner = User::factory()->forRestaurant(Restaurant::factory()->create())->role('owner')->create();
    $this->actingAs($owner);

    Livewire::test('staff-manager')
        ->call('create')
        ->set('name', 'Asha')
        ->set('email', 'asha@floor.test')
        ->set('role', 'waiter')
        ->set('pin', '4321')
        ->set('zone', 'B')
        ->call('save')
        ->assertHasNoErrors();

    $waiter = User::withoutGlobalScopes()->where('email', 'asha@floor.test')->first();

    expect($waiter)->not->toBeNull()
        ->and($waiter->restaurant_id)->toBe($owner->restaurant_id)
        ->and($waiter->hasRole('waiter'))->toBeTrue()
        ->and($waiter->zone)->toBe('B')
        ->and(Hash::check('4321', $waiter->pin))->toBeTrue();
});

it('requires a PIN for a new pin-login staff member', function () {
    $owner = User::factory()->forRestaurant(Restaurant::factory()->create())->role('owner')->create();
    $this->actingAs($owner);

    Livewire::test('staff-manager')
        ->call('create')
        ->set('name', 'NoPin')
        ->set('email', 'nopin@floor.test')
        ->set('role', 'kitchen')
        ->call('save')
        ->assertHasErrors('pin');
});

it('will not let an owner deactivate their own account', function () {
    $owner = User::factory()->forRestaurant(Restaurant::factory()->create())->role('owner')->create(['is_active' => true]);
    $this->actingAs($owner);

    Livewire::test('staff-manager')
        ->call('toggle', $owner->id)
        ->assertHasErrors('staff');

    expect($owner->fresh()->is_active)->toBeTrue();
});

it('adds a receptionist with a password', function () {
    $owner = User::factory()->forRestaurant(Restaurant::factory()->create())->role('owner')->create();
    $this->actingAs($owner);

    Livewire::test('staff-manager')
        ->call('create')
        ->set('name', 'Rita')
        ->set('email', 'rita@floor.test')
        ->set('role', 'receptionist')
        ->set('password', 'password123')
        ->call('save')
        ->assertHasNoErrors();

    $rita = User::withoutGlobalScopes()->where('email', 'rita@floor.test')->first();

    expect($rita)->not->toBeNull()
        ->and($rita->hasRole('receptionist'))->toBeTrue()
        ->and(Hash::check('password123', $rita->password))->toBeTrue();
});

it('errors clearly on a too-short password instead of doing nothing', function () {
    $owner = User::factory()->forRestaurant(Restaurant::factory()->create())->role('owner')->create();
    $this->actingAs($owner);

    Livewire::test('staff-manager')
        ->call('create')
        ->set('name', 'Rita')
        ->set('email', 'rita@floor.test')
        ->set('role', 'receptionist')
        ->set('password', 'short')
        ->call('save')
        ->assertHasErrors('password');

    expect(User::withoutGlobalScopes()->where('email', 'rita@floor.test')->exists())->toBeFalse();
});

it('adds a receptionist even after a PIN was typed under the default waiter role', function () {
    $owner = User::factory()->forRestaurant(Restaurant::factory()->create())->role('owner')->create();
    $this->actingAs($owner);

    // Reproduces the report: type a PIN while role is waiter, then switch to
    // receptionist. The stray PIN must not block the password-based save.
    Livewire::test('staff-manager')
        ->call('create')
        ->set('pin', '12')            // typed while default role = waiter
        ->set('role', 'receptionist') // switching clears the stray PIN
        ->set('name', 'Rita')
        ->set('email', 'rita2@floor.test')
        ->set('password', 'password123')
        ->call('save')
        ->assertHasNoErrors();

    expect(User::withoutGlobalScopes()->where('email', 'rita2@floor.test')->first()?->hasRole('receptionist'))->toBeTrue();
});

it('rejects a PIN already used by another staff member in the restaurant', function () {
    $restaurant = Restaurant::factory()->create();
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();
    User::factory()->forRestaurant($restaurant)->role('waiter')->withPin('4321')->create();
    $this->actingAs($owner);

    Livewire::test('staff-manager')
        ->call('create')
        ->set('name', 'Dup')
        ->set('email', 'dup@floor.test')
        ->set('role', 'kitchen')
        ->set('pin', '4321') // clashes
        ->call('save')
        ->assertHasErrors('pin');

    expect(User::withoutGlobalScopes()->where('email', 'dup@floor.test')->exists())->toBeFalse();
});

it('blocks a non-owner from the outlets and staff screens', function () {
    $restaurant = Restaurant::factory()->create();
    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create();

    $this->actingAs($waiter)->get(route('outlets'))->assertForbidden();
    $this->actingAs($waiter)->get(route('staff'))->assertForbidden();
});
