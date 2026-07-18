<?php

namespace App\Services;

use App\Enums\TaxMode;
use App\Models\Restaurant;
use App\Models\TableSession;

/**
 * The single tax + rounding authority. Given a food subtotal, service charge and
 * discount, it produces the GST breakup (CGST/SGST), cash rounding, and final
 * total — all in bcmath decimal strings, never float. Fed by
 * {@see TableSession::computeTotals()} so guest, reception, invoice
 * and PDF all read the same numbers.
 *
 * GST is charged on the taxable food value (subtotal − discount); the service
 * charge is added after tax. Rate is `settings.gst_rate` (default 5%).
 */
class TaxCalculator
{
    /**
     * @return array{
     *     subtotal: string, discount: string, service_charge: string,
     *     tax: string, tax_breakup: array<string, mixed>, rounding: string, total: string
     * }
     */
    public function for(Restaurant $restaurant, string $subtotal, string $serviceCharge, string $discount = '0'): array
    {
        $taxable = bcsub($subtotal, $discount, 2);

        if ($restaurant->tax_mode === TaxMode::None) {
            $tax = '0.00';
            $breakup = [];
        } else {
            $rate = (string) ($restaurant->settings['gst_rate'] ?? 5);
            $tax = bcdiv(bcmul($taxable, $rate, 4), '100', 2);
            $cgst = bcdiv($tax, '2', 2);
            $sgst = bcsub($tax, $cgst, 2); // absorb any half-paisa so cgst + sgst == tax
            $breakup = ['rate' => (float) $rate, 'cgst' => $cgst, 'sgst' => $sgst];
        }

        $preRounding = bcadd(bcadd($taxable, $serviceCharge, 2), $tax, 2);
        $rounded = number_format(round((float) $preRounding), 2, '.', '');
        $rounding = bcsub($rounded, $preRounding, 2);

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'service_charge' => $serviceCharge,
            'tax' => $tax,
            'tax_breakup' => $breakup,
            'rounding' => $rounding,
            'total' => $rounded,
        ];
    }
}
