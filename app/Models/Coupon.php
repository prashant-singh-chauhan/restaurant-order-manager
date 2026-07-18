<?php

namespace App\Models;

use App\Actions\ApplyCouponAction;
use App\Concerns\BelongsToRestaurant;
use App\Concerns\HasPublicUuid;
use App\Enums\CouponType;
use Database\Factories\CouponFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A discount code, scoped to one restaurant (UNIQUE(restaurant_id, code)). All
 * of the rules — validity window, minimum order, percent cap, happy hours, usage
 * limit, first-visit — are enforced in {@see ApplyCouponAction},
 * never in the UI alone.
 */
#[Fillable([
    'restaurant_id', 'code', 'type', 'value', 'min_order', 'max_discount',
    'valid_from', 'valid_to', 'happy_hours', 'usage_limit', 'used_count',
    'first_visit_only', 'is_active',
])]
class Coupon extends Model
{
    /** @use HasFactory<CouponFactory> */
    use BelongsToRestaurant, HasFactory, HasPublicUuid;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CouponType::class,
            'value' => 'decimal:2',
            'min_order' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'valid_from' => 'datetime',
            'valid_to' => 'datetime',
            'happy_hours' => 'array',
            'first_visit_only' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
