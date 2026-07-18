<?php

namespace App\Actions;

use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Events\OrderRoundAccepted;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reception accepts a placed round: the round and its still-placed items move to
 * Accepted, and the guest + boards are notified.
 */
class AcceptOrderRound
{
    public function handle(Order $order): Order
    {
        if ($order->status !== OrderStatus::Placed) {
            throw ValidationException::withMessages(['order' => __('This round has already been actioned.')]);
        }

        DB::transaction(function () use ($order) {
            $order->update(['status' => OrderStatus::Accepted]);
            $order->items()
                ->where('status', OrderItemStatus::Placed->value)
                ->update(['status' => OrderItemStatus::Accepted->value]);
        });

        OrderRoundAccepted::dispatch($order);

        return $order;
    }
}
