<?php

namespace App\Events;

use App\Events\Concerns\OnBroadcastsQueue;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An online payment settled an invoice. The guest pay screen flips to "paid" and
 * reception's board drops the table — both driven off this one broadcast.
 */
class PaymentSucceeded implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, OnBroadcastsQueue, SerializesModels;

    public function __construct(public Invoice $invoice, public Payment $payment) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel("restaurant.{$this->invoice->restaurant_id}.reception")];

        if ($session = $this->invoice->session) {
            $channels[] = new PrivateChannel("session.{$session->uuid}");
        }

        return $channels;
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'invoice_uuid' => $this->invoice->uuid,
            'payment_uuid' => $this->payment->uuid,
            'amount' => $this->payment->amount,
        ];
    }
}
