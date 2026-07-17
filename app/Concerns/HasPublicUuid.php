<?php

namespace App\Concerns;

use Illuminate\Database\Eloquent\Concerns\HasUuids;

/**
 * Gives a model a public, route-facing UUID (`uuid` column) alongside its
 * integer primary key. Internal joins stay on the fast auto-increment `id`;
 * every URL and API payload exposes the unguessable UUID instead.
 *
 * Laravel's HasUuids emits UUIDv7 (time-ordered) on Laravel 13, preserving
 * B-tree insert locality on high-write tables.
 */
trait HasPublicUuid
{
    use HasUuids;

    /**
     * Generate a UUID for the `uuid` column only — never the primary key.
     *
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * Bind route parameters against the UUID, not the integer id.
     */
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
