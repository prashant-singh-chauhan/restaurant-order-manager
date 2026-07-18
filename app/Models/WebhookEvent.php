<?php

namespace App\Models;

use App\Enums\Gateway;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The idempotency ledger for inbound gateway webhooks. Not tenant-scoped — a
 * webhook arrives with no authenticated user, and the row is keyed by the
 * gateway's own event id (UNIQUE(gateway, event_id)). Persisting it before any
 * work means a replay collides on insert and is never processed a second time.
 */
#[Fillable(['gateway', 'event_id', 'type', 'payload', 'processed_at'])]
class WebhookEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gateway' => Gateway::class,
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
