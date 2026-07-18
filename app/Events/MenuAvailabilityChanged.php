<?php

namespace App\Events;

use App\Events\Concerns\OnBroadcastsQueue;
use App\Models\MenuItem;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An item's availability flipped (e.g. sold out mid-service). Broadcasts on a
 * public per-restaurant menu channel so an already-open guest menu greys the
 * item out live. Availability is not sensitive, so the channel is public.
 */
class MenuAvailabilityChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, OnBroadcastsQueue, SerializesModels;

    public function __construct(public MenuItem $item) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [new Channel("restaurant.{$this->item->restaurant_id}.menu")];
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'item_uuid' => $this->item->uuid,
            'is_available' => $this->item->is_available,
        ];
    }
}
