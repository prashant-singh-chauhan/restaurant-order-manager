<?php

use App\Models\Restaurant;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('generates a version-7 uuid on create', function () {
    $restaurant = Restaurant::factory()->create();

    expect($restaurant->uuid)->not->toBeNull()
        // Position 14 of a canonical UUID string is the version nibble.
        ->and($restaurant->uuid[14])->toBe('7');
});

it('exposes the uuid as the route key, not the integer id', function () {
    $restaurant = Restaurant::factory()->create();

    expect($restaurant->getRouteKeyName())->toBe('uuid')
        ->and($restaurant->getRouteKey())->toBe($restaurant->uuid);
});

it('keeps an auto-incrementing integer primary key for joins', function () {
    $restaurant = Restaurant::factory()->create();

    expect($restaurant->getKeyName())->toBe('id')
        ->and($restaurant->getIncrementing())->toBeTrue()
        ->and($restaurant->id)->toBeInt();
});

it('rejects a tampered uuid at route binding (404, never a wrong tenant)', function () {
    Restaurant::factory()->create();

    // A malformed UUID must never fall through to a valid record; L13 raises
    // ModelNotFoundException, which the router renders as a 404.
    expect(fn () => (new Restaurant)->resolveRouteBinding('not-a-real-uuid'))
        ->toThrow(ModelNotFoundException::class);
});
