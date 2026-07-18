<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single guest device authorised for a table session. Not tenant-scoped
 * directly — access is always via its session, and it is resolved by the opaque
 * token hash, which is unguessable and unique across all tenants.
 */
#[Fillable(['session_id', 'token_hash', 'last_seen_at'])]
#[Hidden(['token_hash'])]
class SessionDevice extends Model
{
    const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<TableSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(TableSession::class, 'session_id');
    }
}
