<?php

use App\Models\ActivityLog;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

it('lets a super admin impersonate a tenant owner, writing an audit row', function () {
    $admin = User::factory()->role('super-admin')->create(); // no restaurant
    $owner = User::factory()->forRestaurant(Restaurant::factory()->create())->role('owner')->create();

    $this->actingAs($admin)
        ->post(route('impersonate.start', $owner))
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($owner);

    expect(session('impersonator_id'))->toBe($admin->id)
        ->and(ActivityLog::withoutGlobalScopes()->where('action', 'impersonation.started')->where('subject_id', $owner->id)->count())->toBe(1);
});

it('lets the impersonated user drop back to the super admin', function () {
    $admin = User::factory()->role('super-admin')->create();
    $owner = User::factory()->forRestaurant(Restaurant::factory()->create())->role('owner')->create();

    $this->actingAs($admin)->post(route('impersonate.start', $owner));

    $this->post(route('impersonate.stop'))->assertRedirect(route('dashboard.admin'));

    // Impersonation is cleared; the admin identity is restored (a super-admin-only
    // page is reachable again in a fresh request).
    expect(session('impersonator_id'))->toBeNull();
    $this->get(route('dashboard.admin'))->assertOk();
});

it('forbids a non-super-admin from impersonating', function () {
    $restaurant = Restaurant::factory()->create();
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();
    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create(); // same tenant → resolvable

    $this->actingAs($owner)->post(route('impersonate.start', $waiter))->assertForbidden();

    expect(session('impersonator_id'))->toBeNull();
});

it('will not impersonate another super admin', function () {
    $admin = User::factory()->role('super-admin')->create();
    $other = User::factory()->role('super-admin')->create();

    $this->actingAs($admin)->post(route('impersonate.start', $other))->assertForbidden();
});

it('overrides a tenant plan from the console and blocks non-super-admins', function () {
    $admin = User::factory()->role('super-admin')->create();
    $restaurant = Restaurant::factory()->create();
    $targetPlan = Plan::factory()->create(['name' => 'Enterprise']);

    Livewire::actingAs($admin)->test('platform-console')
        ->call('overridePlan', $restaurant->id, $targetPlan->id);

    expect($restaurant->fresh()->plan_id)->toBe($targetPlan->id);

    // A non-super-admin cannot even mount the console.
    $owner = User::factory()->forRestaurant(Restaurant::factory()->create())->role('owner')->create();
    Livewire::actingAs($owner)->test('platform-console')->assertForbidden();
});

it('resolves a tenant by subdomain and 404s an unknown slug', function () {
    Restaurant::factory()->create(['name' => 'Spice Route', 'slug' => 'spice-route', 'is_active' => true]);

    $this->get('http://spice-route.'.config('app.tenant_domain'))
        ->assertOk()
        ->assertSee('Spice Route');

    $this->get('http://nope.'.config('app.tenant_domain'))->assertNotFound();
});

it('404s a suspended tenant subdomain', function () {
    Restaurant::factory()->create(['slug' => 'closed-cafe', 'is_active' => false]);

    $this->get('http://closed-cafe.'.config('app.tenant_domain'))->assertNotFound();
});
