<?php

namespace App\Events;

use App\Events\Concerns\OnBroadcastsQueue;
use App\Models\OrderItem;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OrderItemStatusUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, OnBroadcastsQueue, SerializesModels;

    public function __construct(public OrderItem $item) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $restaurant = $this->item->restaurant_id;

        return [
            new PrivateChannel("restaurant.{$restaurant}.reception"),
            new PrivateChannel("restaurant.{$restaurant}.kds.{$this->item->station->value}"),
            new PrivateChannel("session.{$this->item->order->session->uuid}"),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'item_uuid' => $this->item->uuid,
            'status' => $this->item->status->value,
            'station' => $this->item->station->value,
            'session_uuid' => $this->item->order->session->uuid,
        ];
    }
}
