<?php

namespace App\Models;

use App\Concerns\BelongsToRestaurant;
use App\Concerns\InvalidatesMenuCache;
use Database\Factories\ItemVariantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['restaurant_id', 'item_id', 'name', 'price_delta', 'sort_order'])]
class ItemVariant extends Model
{
    /** @use HasFactory<ItemVariantFactory> */
    use BelongsToRestaurant, HasFactory, InvalidatesMenuCache;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_delta' => 'decimal:2',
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
