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
 * An AI job finished enriching an item (calories, description, …). The menu
 * editor listens and pops the value + a confidence badge in live. Enrichment is
 * public menu content, so it rides the same public menu channel as availability.
 */
class MenuItemEnriched implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, OnBroadcastsQueue, SerializesModels;

    public function __construct(public MenuItem $item, public string $field) {}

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
            'field' => $this->field,
        ];
    }
}
