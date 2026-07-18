<?php

namespace App\Events;

use App\Events\Concerns\OnBroadcastsQueue;
use App\Models\Review;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A guest left a low rating (≤3★). Reception is pinged so a manager can make it
 * right at the table before the guest leaves — a private save, never a public
 * airing.
 */
class LowRatingFlagged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, OnBroadcastsQueue, SerializesModels;

    public function __construct(public Review $review) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("restaurant.{$this->review->restaurant_id}.reception")];
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'review_uuid' => $this->review->uuid,
            'rating' => $this->review->rating,
        ];
    }
}
