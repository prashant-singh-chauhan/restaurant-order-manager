<?php

namespace App\Events;

use App\Events\Concerns\OnBroadcastsQueue;
use App\Models\Order;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OrderRoundPlaced implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, OnBroadcastsQueue, SerializesModels;

    public function __construct(public Order $order) {}

    /**
     * Reception sees the whole round; each KDS station sees only its own items.
     *
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $restaurant = $this->order->restaurant_id;
        $channels = [new PrivateChannel("restaurant.{$restaurant}.reception")];

        foreach ($this->order->items->pluck('station')->unique() as $station) {
            $channels[] = new PrivateChannel("restaurant.{$restaurant}.kds.{$station->value}");
        }

        return $channels;
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'order_uuid' => $this->order->uuid,
            'round_no' => $this->order->round_no,
            'session_uuid' => $this->order->session->uuid,
        ];
    }
}
