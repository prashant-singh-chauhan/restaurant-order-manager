<?php

namespace App\Models;

use App\Concerns\BelongsToRestaurant;
use App\Concerns\HasI18nContent;
use App\Concerns\HasPublicUuid;
use App\Concerns\InvalidatesMenuCache;
use App\Enums\ContentSource;
use Database\Factories\MenuItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'restaurant_id', 'category_id', 'name', 'description', 'price', 'veg_flag', 'image',
    'prep_minutes', 'calories', 'calorie_source', 'description_source', 'macros', 'allergens',
    'diet_tags', 'rating_avg', 'rating_count', 'is_available', 'stock_count', 'sort_order',
])]
class MenuItem extends Model
{
    /** @use HasFactory<MenuItemFactory> */
    use BelongsToRestaurant, HasFactory, HasI18nContent, HasPublicUuid, InvalidatesMenuCache, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'macros' => 'array',
            'allergens' => 'array',
            'diet_tags' => 'array',
            'price' => 'decimal:2',
            'veg_flag' => 'boolean',
            'is_available' => 'boolean',
            'calorie_source' => ContentSource::class,
            'description_source' => ContentSource::class,
            'rating_avg' => 'decimal:2',
        ];
    }

    /**
     * Selling price for an optional variant: base price + the variant's delta.
     * Kept in decimal string arithmetic (bcmath) — never float — for money.
     */
    public function priceFor(?ItemVariant $variant = null): string
    {
        return bcadd((string) $this->price, (string) ($variant?->price_delta ?? '0'), 2);
    }

    /**
     * @return BelongsTo<MenuCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'category_id');
    }

    /**
     * @return HasMany<ItemVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ItemVariant::class, 'item_id');
    }

    /**
     * @return HasMany<ItemAddon, $this>
     */
    public function addons(): HasMany
    {
        return $this->hasMany(ItemAddon::class, 'item_id');
    }
}
