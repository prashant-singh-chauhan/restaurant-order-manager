<?php

use App\Actions\CreateTablesInBulk;
use App\Broadcasting\KdsChannel;
use App\Exceptions\PlanLimitException;
use App\Models\Outlet;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

function starterRestaurant(): Restaurant
{
    return Restaurant::factory()->create(['plan_id' => Plan::factory()->starter()->create()->id]);
}

it('rejects the 11th table on Starter at the action layer', function () {
    $restaurant = starterRestaurant(); // tables limit = 10
    $outlet = Outlet::factory()->forRestaurant($restaurant)->create();

    // First 10 are fine.
    app(CreateTablesInBulk::class)->handle($outlet, 'T-', 1, 10, null, 4);

    // The 11th trips the limit — no partial write.
    expect(fn () => app(CreateTablesInBulk::class)->handle($outlet, 'T-', 11, 11, null, 4))
        ->toThrow(PlanLimitException::class);

    expect(Table::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->count())->toBe(10);
});

it('enforces the outlet limit on Starter', function () {
    $restaurant = starterRestaurant(); // outlets limit = 1
    Outlet::factory()->forRestaurant($restaurant)->create();

    $this->actingAs(User::factory()->forRestaurant($restaurant)->role('owner')->create());

    Livewire::test('outlet-manager')
        ->call('create')
        ->set('name', 'Second Outlet')
        ->call('save')
        ->assertHasErrors('name');

    expect(Outlet::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->count())->toBe(1);
});

it('enforces the staff limit on Starter', function () {
    $restaurant = starterRestaurant(); // staff limit = 3
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();
    User::factory()->count(2)->forRestaurant($restaurant)->role('waiter')->create(); // now 3 total

    $this->actingAs($owner);

    Livewire::test('staff-manager')
        ->call('create')
        ->set('name', 'Fourth')
        ->set('email', 'fourth@floor.test')
        ->set('role', 'waiter')
        ->set('pin', '1234')
        ->call('save')
        ->assertHasErrors('staff');

    expect(User::withoutGlobalScopes()->where('restaurant_id', $restaurant->id)->count())->toBe(3);
});

it('blocks the KDS route and channel when the plan lacks the feature', function () {
    $restaurant = starterRestaurant(); // kds = false
    $kitchen = User::factory()->forRestaurant($restaurant)->role('kitchen')->create();

    $this->actingAs($kitchen)->get(route('dashboard.kitchen'))->assertForbidden();

    expect((new KdsChannel)->join($kitchen->fresh(), $restaurant->id, 'kitchen'))->toBeFalse();
});

it('allows the KDS route and channel when the plan includes the feature', function () {
    $restaurant = Restaurant::factory()->create(); // factory default: kds = true
    $kitchen = User::factory()->forRestaurant($restaurant)->role('kitchen')->create();

    $this->actingAs($kitchen)->get(route('dashboard.kitchen'))->assertOk();

    expect((new KdsChannel)->join($kitchen->fresh(), $restaurant->id, 'kitchen'))->toBeTrue();
});
