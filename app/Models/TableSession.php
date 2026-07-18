<?php

namespace App\Models;

use App\Concerns\BelongsToRestaurant;
use App\Concerns\HasPublicUuid;
use App\Enums\SessionStatus;
use Database\Factories\TableSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'restaurant_id', 'table_id', 'status', 'share_code',
    'guest_phone', 'guest_count', 'opened_by', 'last_activity_at', 'closed_at',
])]
class TableSession extends Model
{
    /** @use HasFactory<TableSessionFactory> */
    use BelongsToRestaurant, HasFactory, HasPublicUuid;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SessionStatus::class,
            'last_activity_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return $this->status === SessionStatus::Open;
    }

    /**
     * @return BelongsTo<Table, $this>
     */
    public function table(): BelongsTo
    {
        return $this->belongsTo(Table::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'session_id');
    }

    /**
     * @return HasMany<SessionDevice, $this>
     */
    public function devices(): HasMany
    {
        return $this->hasMany(SessionDevice::class, 'session_id');
    }
}
