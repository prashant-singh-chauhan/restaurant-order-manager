<?php

use App\Models\ActivityLog;
use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RoleSeeder::class));

it('shows the tables page to an owner and blocks a waiter', function () {
    $restaurant = Restaurant::factory()->create();
    Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create(['name' => 'T-01']);
    $owner = User::factory()->forRestaurant($restaurant)->role('owner')->create();
    $waiter = User::factory()->forRestaurant($restaurant)->role('waiter')->create();

    $this->actingAs($owner)->get('/tables')->assertOk()->assertSee('Tables & QR Codes')->assertSee('T-01');
    $this->actingAs($waiter)->get('/tables')->assertForbidden();
});

it('bulk-creates tables from the manager', function () {
    $restaurant = Restaurant::factory()->create();
    $outlet = Outlet::factory()->forRestaurant($restaurant)->create();
    $this->actingAs(User::factory()->forRestaurant($restaurant)->role('owner')->create());

    Livewire::test('table-manager')
        ->set('bulkOutletId', $outlet->id)
        ->set('bulkPrefix', 'T-')
        ->set('bulkFrom', 1)
        ->set('bulkTo', 5)
        ->set('bulkZone', 'Ground')
        ->set('bulkSeats', 4)
        ->call('createBulk')
        ->assertHasNoErrors();

    expect(Table::withoutGlobalScopes()->where('outlet_id', $outlet->id)->count())->toBe(5);
});

it('regenerates a QR from the manager and audits it', function () {
    $restaurant = Restaurant::factory()->create();
    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create();
    $this->actingAs(User::factory()->forRestaurant($restaurant)->role('owner')->create());

    Livewire::test('table-manager')
        ->set('regenTableId', $table->id)
        ->call('regenerate');

    expect($table->fresh()->qr_signature_version)->toBe(2)
        ->and(ActivityLog::withoutGlobalScopes()->where('action', 'table.qr_regenerated')->count())->toBe(1);
});

it('renders an inline QR preview for a table', function () {
    $restaurant = Restaurant::factory()->create();
    $table = Table::factory()->forOutlet(Outlet::factory()->forRestaurant($restaurant)->create())->create(['name' => 'T-07']);
    $this->actingAs(User::factory()->forRestaurant($restaurant)->role('owner')->create());

    Livewire::test('table-manager')
        ->set('previewTableId', $table->id)
        ->assertSee('T-07')
        ->assertSeeHtml('<svg');
});
