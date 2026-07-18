<?php

namespace App\Actions;

use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Events\OrderRoundRejected;
use App\Models\Order;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reception rejects a placed round with a reason: the round is Rejected and its
 * items voided (audited to the staff member). Rejected rounds never count toward
 * the bill (computeTotals excludes them).
 */
class RejectOrderRound
{
    public function handle(Order $order, User $staff, ?string $reason = null): Order
    {
        if ($order->status !== OrderStatus::Placed) {
            throw ValidationException::withMessages(['order' => __('This round has already been actioned.')]);
        }

        $order->loadMissing('items.menuItem');

        DB::transaction(function () use ($order, $staff, $reason) {
            $order->update(['status' => OrderStatus::Rejected]);
            $order->items()->update([
                'status' => OrderItemStatus::Voided->value,
                'voided_by' => $staff->id,
                'voided_at' => now(),
                'void_reason' => $reason,
            ]);

            // Put any drawn-down stock back — the round never happened.
            foreach ($order->items as $item) {
                if ($item->menuItem !== null) {
                    app(StockService::class)->restore($item->menuItem, $item->qty);
                }
            }
        });

        OrderRoundRejected::dispatch($order, $reason);

        return $order;
    }
}
