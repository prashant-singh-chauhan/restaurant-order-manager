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
use Illuminate\Database\Eloquent\Relations\HasOne;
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
     * Whether the restaurant's plan includes a feature flag (kds, loyalty, ai …).
     * A restaurant with no plan has nothing beyond the base surface.
     */
    public function hasFeature(string $feature): bool
    {
        return (bool) data_get($this->plan?->features, $feature, false);
    }

    /**
     * The plan's ceiling for a resource (tables/outlets/staff/…). `null` means
     * unlimited — both an explicit null in the plan and an absent key.
     */
    public function planLimit(string $resource): ?int
    {
        $limits = $this->plan?->limits ?? [];

        return array_key_exists($resource, $limits) ? $limits[$resource] : null;
    }

    /**
     * @return HasOne<Subscription, $this>
     */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->latestOfMany();
    }

    /**
     * Whether the tenant may still perform write operations. A restaurant with no
     * subscription (e.g. free Starter) is always operational; a `past_due` or
     * `canceled` one is locked.
     */
    public function subscriptionAllowsWrites(): bool
    {
        $subscription = $this->subscription;

        return $subscription === null || $subscription->status->isOperational();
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

    /**
     * The restaurant's owner account — the target for super-admin impersonation.
     */
    public function ownerUser(): ?User
    {
        return $this->users()->role('owner')->first();
    }
}
