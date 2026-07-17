<?php

namespace App\Models;

use App\Concerns\BelongsToRestaurant;
use App\Concerns\HasPublicUuid;
use Database\Factories\OutletFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'restaurant_id', 'name', 'address', 'lat', 'lng', 'hours', 'is_active', 'sort_order',
])]
class Outlet extends Model
{
    /** @use HasFactory<OutletFactory> */
    use BelongsToRestaurant, HasFactory, HasPublicUuid, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hours' => 'array',
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
