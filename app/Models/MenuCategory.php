<?php

namespace App\Models;

use App\Concerns\BelongsToRestaurant;
use App\Concerns\HasI18nContent;
use App\Concerns\HasPublicUuid;
use App\Concerns\InvalidatesMenuCache;
use App\Enums\Station;
use Database\Factories\MenuCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['restaurant_id', 'name', 'station', 'daypart', 'sort_order', 'is_active'])]
class MenuCategory extends Model
{
    /** @use HasFactory<MenuCategoryFactory> */
    use BelongsToRestaurant, HasFactory, HasI18nContent, HasPublicUuid, InvalidatesMenuCache, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'name' => 'array',
            'daypart' => 'array',
            'station' => Station::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<MenuItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class, 'category_id');
    }
}
