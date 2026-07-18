<?php

namespace App\Models;

use App\Concerns\BelongsToRestaurant;
use App\Concerns\HasPublicUuid;
use App\Enums\TableStatus;
use Database\Factories\TableFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\URL;

#[Fillable(['restaurant_id', 'outlet_id', 'name', 'zone', 'seats', 'status', 'sort_order'])]
class Table extends Model
{
    /** @use HasFactory<TableFactory> */
    use BelongsToRestaurant, HasFactory, HasPublicUuid, SoftDeletes;

    /**
     * Start every table at signature version 1 in memory, so qrUrl() is correct
     * immediately after creation (the DB default isn't reflected back otherwise).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'qr_signature_version' => 1,
        'status' => 'free',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TableStatus::class,
            'qr_last_generated_at' => 'datetime',
        ];
    }

    /**
     * The signed scan URL encoded in this table's QR. The `v` param carries the
     * signature version so a regenerated QR invalidates every printed copy: the
     * old URL stays validly *signed*, but its stale `v` fails the scan check.
     */
    public function qrUrl(): string
    {
        return URL::signedRoute('table.scan', [
            'table' => $this,
            'v' => $this->qr_signature_version,
        ]);
    }

    /**
     * Rotate the QR: bump the signature version, killing every printed copy.
     */
    public function regenerateQr(): void
    {
        // Direct assignment — qr_signature_version is intentionally not fillable,
        // so update() would silently drop it.
        $this->qr_signature_version += 1;
        $this->qr_last_generated_at = now();
        $this->save();
    }

    /**
     * @return BelongsTo<Outlet, $this>
     */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /**
     * @return HasMany<TableSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(TableSession::class);
    }
}
