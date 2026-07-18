<?php

namespace App\Http\Controllers;

use App\Contracts\PaymentGateway;
use App\Enums\Gateway;
use App\Jobs\ProcessGatewayWebhook;
use App\Models\WebhookEvent;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The single inbound door for gateway webhooks. Two defences run before any work:
 * the HMAC is verified against the RAW body (nothing is parsed until it passes),
 * then the event is banked insert-first — the UNIQUE(gateway, event_id) constraint
 * turns a replay into a no-op 200. The actual settlement is queued so the gateway
 * gets its sub-2s acknowledgement.
 */
class PaymentWebhookController extends Controller
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    public function razorpay(Request $request): JsonResponse
    {
        $payload = $request->getContent();
        $signature = $request->header('X-Razorpay-Signature', '');

        if (! $this->gateway->verifyWebhookSignature($payload, $signature)) {
            return response()->json(['error' => 'invalid signature'], 400);
        }

        /** @var array<string, mixed> $data */
        $data = json_decode($payload, true) ?: [];
        $eventId = $request->header('X-Razorpay-Event-Id') ?: ($data['id'] ?? null);

        if (! $eventId) {
            return response()->json(['error' => 'missing event id'], 400);
        }

        try {
            $event = WebhookEvent::create([
                'gateway' => Gateway::Razorpay,
                'event_id' => $eventId,
                'type' => $data['event'] ?? null,
                'payload' => $data,
            ]);
        } catch (QueryException) {
            // A replay — the event id is already banked. Provably not reprocessed.
            return response()->json(['status' => 'duplicate'], 200);
        }

        ProcessGatewayWebhook::dispatch($event->id);

        return response()->json(['status' => 'ok'], 200);
    }
}
