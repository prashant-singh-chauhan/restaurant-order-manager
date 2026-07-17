<?php

namespace App\Models;

use App\Concerns\BelongsToRestaurant;
use App\Concerns\InvalidatesMenuCache;
use Database\Factories\ItemAddonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['restaurant_id', 'item_id', 'name', 'price', 'max_qty', 'sort_order'])]
class ItemAddon extends Model
{
    /** @use HasFactory<ItemAddonFactory> */
    use BelongsToRestaurant, HasFactory, InvalidatesMenuCache;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<MenuItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'item_id');
    }
}
