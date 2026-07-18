<?php

namespace App\Contracts;

use App\Models\Invoice;

/**
 * The seam between the app and a payment provider. Everything the payment core
 * needs — order creation, webhook authenticity, reconciliation, refunds — goes
 * through here, so the provider (Razorpay today) is swappable and fakeable.
 */
interface PaymentGateway
{
    /**
     * Create (or return) the gateway order the guest checkout will pay against.
     * Returns the gateway order id.
     */
    public function createOrder(Invoice $invoice): string;

    /**
     * Prove an inbound webhook was signed by the gateway, using the raw request
     * body — parse nothing until this passes.
     */
    public function verifyWebhookSignature(string $payload, string $signature): bool;

    /**
     * Fetch a single payment's current state from the gateway — the source of
     * truth the reconciliation sweep trusts when a webhook never arrived.
     *
     * @return array<string, mixed>
     */
    public function fetchPayment(string $paymentId): array;

    /**
     * Fetch every payment recorded against a gateway order. The reconciliation
     * sweep walks these to recover captures whose webhook was lost.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchPaymentsForOrder(string $orderId): array;

    /**
     * Refund a captured payment (full amount). Used when an online capture lands
     * on an invoice already settled in cash — the loser of the race is made whole.
     */
    public function refund(string $paymentId, string $amount): void;
}
