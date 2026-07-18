<?php

namespace App\Events;

use App\Events\Concerns\OnBroadcastsQueue;
use App\Models\ServiceRequest;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ServiceRequested implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, OnBroadcastsQueue, SerializesModels;

    public function __construct(public ServiceRequest $request) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("restaurant.{$this->request->restaurant_id}.reception")];
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'type' => $this->request->type->value,
            'table' => [
                'uuid' => $this->request->table->uuid,
                'name' => $this->request->table->name,
            ],
            'session_uuid' => $this->request->session->uuid,
        ];
    }
}
