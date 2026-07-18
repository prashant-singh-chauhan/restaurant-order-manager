<?php

use App\Models\Outlet;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('accepts a validly signed scan URL at the current version', function () {
    $table = Table::factory()->create(['name' => 'T-01']);

    // A valid scan is accepted (opens a session and redirects), never 403.
    $this->get($table->qrUrl())->assertRedirect(route('guest.session'));
});

it('rejects an unsigned scan URL', function () {
    $table = Table::factory()->create();

    $this->get("/t/{$table->uuid}?v={$table->qr_signature_version}")->assertForbidden();
});

it('rejects a tampered scan URL', function () {
    $table = Table::factory()->create();

    $tampered = preg_replace('/signature=[a-f0-9]+/', 'signature=deadbeef', $table->qrUrl());

    $this->get($tampered)->assertForbidden();
});

it('kills every printed QR when the signature version is bumped', function () {
    $table = Table::factory()->create();
    $oldUrl = $table->qrUrl();

    $table->regenerateQr();

    // The old URL is still validly *signed*, but its stale v fails the check.
    $this->get($oldUrl)->assertForbidden();
    $this->get($table->fresh()->qrUrl())->assertRedirect(route('guest.session'));
});

it('regenerating one table does not affect another (per-table revocation)', function () {
    $outlet = Outlet::factory()->create();
    $t4 = Table::factory()->forOutlet($outlet)->create(['name' => 'T-04']);
    $t5 = Table::factory()->forOutlet($outlet)->create(['name' => 'T-05']);
    $t5Url = $t5->qrUrl();

    $t4->regenerateQr();

    $this->get($t5Url)->assertRedirect(route('guest.session'));
    $this->get($t4->fresh()->qrUrl())->assertRedirect(route('guest.session'));
});

it('scopes tables to the tenant', function () {
    $restaurantA = Restaurant::factory()->create();
    $restaurantB = Restaurant::factory()->create();
    $tableB = Table::factory()
        ->forOutlet(Outlet::factory()->forRestaurant($restaurantB)->create())
        ->create();

    $this->actingAs(User::factory()->forRestaurant($restaurantA)->create());

    expect(Table::find($tableB->id))->toBeNull();
});

it('rejects a duplicate table name in the same outlet', function () {
    $outlet = Outlet::factory()->create();
    Table::factory()->forOutlet($outlet)->create(['name' => 'T-01']);

    expect(fn () => Table::factory()->forOutlet($outlet)->create(['name' => 'T-01']))
        ->toThrow(QueryException::class);
});

it('seeds demo tables across two zones', function () {
    $this->seed();

    expect(Table::count())->toBeGreaterThanOrEqual(12)
        ->and(Table::withoutGlobalScopes()->distinct()->pluck('zone'))->toHaveCount(2);
});
