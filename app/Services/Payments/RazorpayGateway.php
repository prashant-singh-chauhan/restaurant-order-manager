<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Models\Invoice;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Razorpay driver over its plain REST API (basic auth on the key/secret) — no
 * SDK, so nothing new to trust in the dependency tree and every call is fakeable
 * with Http::fake(). Amounts cross the wire in paise; rupees stay in the app.
 */
class RazorpayGateway implements PaymentGateway
{
    private const BASE = 'https://api.razorpay.com/v1';

    public function __construct(
        private readonly string $key,
        private readonly string $secret,
        private readonly string $webhookSecret,
    ) {}

    public function createOrder(Invoice $invoice): string
    {
        $response = Http::withBasicAuth($this->key, $this->secret)
            ->asJson()
            ->post(self::BASE.'/orders', [
                'amount' => $this->toPaise($invoice->total),
                'currency' => 'INR',
                'receipt' => $invoice->invoice_no,
                'notes' => ['invoice_uuid' => $invoice->uuid],
            ])
            ->throw();

        return $response->json('id');
    }

    public function verifyWebhookSignature(string $payload, string $signature): bool
    {
        if ($signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $payload, $this->webhookSecret);

        // Constant-time compare — never leak how much of the signature matched.
        return hash_equals($expected, $signature);
    }

    public function fetchPayment(string $paymentId): array
    {
        return Http::withBasicAuth($this->key, $this->secret)
            ->get(self::BASE.'/payments/'.$paymentId)
            ->throw()
            ->json();
    }

    public function fetchPaymentsForOrder(string $orderId): array
    {
        return Http::withBasicAuth($this->key, $this->secret)
            ->get(self::BASE.'/orders/'.$orderId.'/payments')
            ->throw()
            ->json('items', []);
    }

    public function refund(string $paymentId, string $amount): void
    {
        Http::withBasicAuth($this->key, $this->secret)
            ->asJson()
            ->post(self::BASE.'/payments/'.$paymentId.'/refund', [
                'amount' => $this->toPaise($amount),
            ])
            ->throw();
    }

    /**
     * Rupees (string, 2dp) → integer paise, without touching a float.
     */
    private function toPaise(string $rupees): int
    {
        $paise = bcmul($rupees, '100', 0);

        if (! is_numeric($paise)) {
            throw new RuntimeException("Invalid money amount: {$rupees}");
        }

        return (int) $paise;
    }
}
