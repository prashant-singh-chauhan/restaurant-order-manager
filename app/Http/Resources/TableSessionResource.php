<?php

namespace App\Http\Resources;

use App\Models\TableSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TableSession
 */
class TableSessionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'status' => $this->status->value,
            'share_code' => $this->share_code,
            'table' => [
                'uuid' => $this->table->uuid,
                'name' => $this->table->name,
            ],
            'totals' => $this->computeTotals(),
            'rounds' => OrderResource::collection($this->whenLoaded('orders')),
        ];
    }
}
