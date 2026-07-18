<?php

namespace Database\Factories;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\TableSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'session_id' => TableSession::factory(),
            'restaurant_id' => fn (array $attributes) => TableSession::withoutGlobalScopes()
                ->findOrFail($attributes['session_id'])->restaurant_id,
            'invoice_no' => '2026-27/'.str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'fiscal_year' => 2026,
            'subtotal' => 200,
            'discount' => 0,
            'service_charge' => 20,
            'tax' => 10,
            'tax_breakup' => ['rate' => 5, 'cgst' => '5.00', 'sgst' => '5.00'],
            'rounding' => 0,
            'total' => 230,
            'status' => InvoiceStatus::Unpaid,
        ];
    }

    public function forSession(TableSession $session): static
    {
        return $this->state(fn (array $attributes) => [
            'session_id' => $session->id,
            'restaurant_id' => $session->restaurant_id,
        ]);
    }
}
