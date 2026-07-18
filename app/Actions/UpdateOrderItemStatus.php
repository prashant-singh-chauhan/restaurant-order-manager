<?php

namespace App\Actions;

use App\Enums\OrderItemStatus;
use App\Events\OrderItemStatusUpdated;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Moves a single line item along its prep lifecycle. Only legal transitions are
 * allowed (see OrderItemStatus::allowedNext) — an illegal jump is rejected so a
 * ticket can't skip states. Timestamps and the void audit are stamped as it moves.
 */
class UpdateOrderItemStatus
{
    public function handle(OrderItem $item, OrderItemStatus $to, User $staff): OrderItem
    {
        if (! $item->status->canTransitionTo($to)) {
            throw ValidationException::withMessages([
                'status' => __('Cannot move an item from :from to :to.', [
                    'from' => $item->status->value,
                    'to' => $to->value,
                ]),
            ]);
        }

        $attributes = ['status' => $to];

        $attributes += match ($to) {
            OrderItemStatus::Ready => ['ready_at' => now()],
            OrderItemStatus::Served => ['served_at' => now()],
            OrderItemStatus::Voided => ['voided_by' => $staff->id, 'voided_at' => now()],
            default => [],
        };

        $item->update($attributes);

        OrderItemStatusUpdated::dispatch($item);

        return $item;
    }
}
