<?php

namespace App\Models;

use App\Concerns\HasPublicUuid;
use App\Enums\TaxMode;
use Database\Factories\RestaurantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'plan_id', 'name', 'slug', 'custom_domain', 'logo', 'gstin', 'tax_mode',
    'currency', 'timezone', 'enabled_locales', 'default_locale',
    'service_charge_pct', 'trial_ends_at', 'settings', 'is_active',
])]
class Restaurant extends Model
{
    /** @use HasFactory<RestaurantFactory> */
    use HasFactory, HasPublicUuid, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled_locales' => 'array',
            'settings' => 'array',
            'trial_ends_at' => 'datetime',
            'service_charge_pct' => 'decimal:2',
            'is_active' => 'boolean',
            'tax_mode' => TaxMode::class,
        ];
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * @return HasMany<Outlet, $this>
     */
    public function outlets(): HasMany
    {
        return $this->hasMany(Outlet::class);
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
