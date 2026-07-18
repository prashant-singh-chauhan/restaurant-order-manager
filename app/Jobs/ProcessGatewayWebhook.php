<?php

namespace App\Jobs;

use App\Actions\ProcessPaymentCapturedAction;
use App\Models\WebhookEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Does the real work behind a webhook after the controller has verified the
 * signature and banked the event — so the HTTP handler answers the gateway in
 * milliseconds. The event row is the idempotency anchor: already-processed
 * events are skipped, so a re-delivered or re-queued job is safe.
 */
class ProcessGatewayWebhook implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $webhookEventId) {}

    public function handle(ProcessPaymentCapturedAction $action): void
    {
        $event = WebhookEvent::find($this->webhookEventId);

        if ($event === null || $event->processed_at !== null) {
            return;
        }

        $data = $event->payload;

        if (($data['event'] ?? null) === 'payment.captured') {
            $entity = $data['payload']['payment']['entity'] ?? [];

            $action->handle(
                gateway: $event->gateway,
                gatewayRef: (string) ($entity['id'] ?? ''),
                gatewayOrderId: (string) ($entity['order_id'] ?? ''),
                amount: bcdiv((string) ($entity['amount'] ?? 0), '100', 2),
            );
        } else {
            Log::info('Ignoring unhandled webhook event type.', [
                'type' => $data['event'] ?? null,
                'event_id' => $event->event_id,
            ]);
        }

        $event->update(['processed_at' => now()]);
    }
}
