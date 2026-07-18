<?php

namespace App\Actions;

use App\Enums\OrderItemStatus;
use App\Events\OrderItemStatusUpdated;
use App\Models\ActivityLog;
use App\Models\OrderItem;
use App\Models\User;

/**
 * Voids a line item on a manager's authority (the caller must have verified the
 * manager PIN). Writes an audit row — a void removes value from the bill, so it
 * always leaves a trail (§0.4) — and re-broadcasts the item.
 */
class VoidOrderItemAction
{
    public function handle(OrderItem $item, User $manager, ?string $reason = null): OrderItem
    {
        $item->update([
            'status' => OrderItemStatus::Voided,
            'voided_by' => $manager->id,
            'voided_at' => now(),
            'void_reason' => $reason,
        ]);

        ActivityLog::record('order_item.voided', $item, [
            'reason' => $reason,
            'item_name' => $item->item_name_snapshot,
        ]);

        OrderItemStatusUpdated::dispatch($item);

        return $item;
    }
}
