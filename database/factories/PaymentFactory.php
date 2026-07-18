<?php

namespace Database\Factories;

use App\Enums\Gateway;
use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(),
            'restaurant_id' => fn (array $attributes) => Invoice::withoutGlobalScopes()
                ->findOrFail($attributes['invoice_id'])->restaurant_id,
            'gateway' => Gateway::Razorpay,
            'gateway_ref' => 'pay_'.fake()->unique()->bothify('##############'),
            'amount' => 230,
            'status' => PaymentStatus::Captured,
            'captured_at' => now(),
        ];
    }

    public function forInvoice(Invoice $invoice): static
    {
        return $this->state(fn (array $attributes) => [
            'invoice_id' => $invoice->id,
            'restaurant_id' => $invoice->restaurant_id,
        ]);
    }
}
