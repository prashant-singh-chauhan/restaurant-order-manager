<?php

namespace App\Models;

use App\Concerns\BelongsToRestaurant;
use App\Concerns\HasPublicUuid;
use Database\Factories\ReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A verified-visit review. Bound to a session (you cannot review without having
 * been at a table), optionally to a single dish (item_id null = an overall
 * review). Ratings of 3 or below are kept private (is_public = false) and routed
 * to reception instead of the public wall.
 */
#[Fillable([
    'restaurant_id', 'session_id', 'item_id', 'rating', 'comment',
    'photos', 'sentiment', 'reply', 'replied_at', 'is_public',
])]
class Review extends Model
{
    /** @use HasFactory<ReviewFactory> */
    use BelongsToRestaurant, HasFactory, HasPublicUuid;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'photos' => 'array',
            'sentiment' => 'array',
            'is_public' => 'boolean',
            'replied_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<TableSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(TableSession::class, 'session_id');
    }

    /**
     * @return BelongsTo<MenuItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'item_id');
    }
}
