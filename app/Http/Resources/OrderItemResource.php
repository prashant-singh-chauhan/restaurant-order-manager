<?php

namespace App\Http\Resources;

use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OrderItem
 */
class OrderItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->item_name_snapshot,
            'qty' => $this->qty,
            'unit_price' => $this->unit_price,
            'addons' => $this->addons ?? [],
            'notes' => $this->notes,
            'status' => $this->status->value,
            'station' => $this->station->value,
        ];
    }
}
