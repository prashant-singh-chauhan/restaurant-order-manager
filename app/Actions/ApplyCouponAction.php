<?php

namespace App\Actions;

use App\Enums\CouponType;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Services\TaxCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Applies a coupon to an (unpaid) invoice, enforcing every rule server-side — the
 * UI is never trusted to have checked. The discount re-runs through the one
 * TaxCalculator engine so tax, rounding and total stay consistent, and the usage
 * count is incremented under a row lock so a limited coupon can't be over-redeemed
 * by two concurrent tables.
 */
class ApplyCouponAction
{
    public function __construct(private readonly TaxCalculator $tax) {}

    public function handle(Invoice $invoice, string $code, bool $isFirstVisit = true): Invoice
    {
        if ($invoice->coupon_id !== null) {
            throw ValidationException::withMessages(['coupon' => __('A coupon is already applied to this bill.')]);
        }

        $coupon = Coupon::withoutGlobalScopes()
            ->where('restaurant_id', $invoice->restaurant_id)
            ->where('code', $code)
            ->first();

        if ($coupon === null || ! $coupon->is_active) {
            throw ValidationException::withMessages(['coupon' => __('That code is not valid.')]);
        }

        $this->assertRedeemable($coupon, $invoice, $isFirstVisit);

        $discount = $this->discountFor($coupon, (string) $invoice->subtotal);

        return DB::transaction(function () use ($invoice, $coupon, $discount): Invoice {
            // Lock the coupon so a limited run can't be over-redeemed under a race.
            $locked = Coupon::withoutGlobalScopes()->whereKey($coupon->id)->lockForUpdate()->first();

            if ($locked->usage_limit !== null && $locked->used_count >= $locked->usage_limit) {
                throw ValidationException::withMessages(['coupon' => __('This coupon has been fully redeemed.')]);
            }

            $totals = $this->tax->for(
                $invoice->restaurant,
                (string) $invoice->subtotal,
                (string) $invoice->service_charge,
                $discount,
            );

            $invoice->update([
                'coupon_id' => $locked->id,
                'discount' => $totals['discount'],
                'tax' => $totals['tax'],
                'tax_breakup' => $totals['tax_breakup'] ?: null,
                'rounding' => $totals['rounding'],
                'total' => $totals['total'],
            ]);

            $locked->increment('used_count');

            return $invoice;
        });
    }

    private function assertRedeemable(Coupon $coupon, Invoice $invoice, bool $isFirstVisit): void
    {
        $now = CarbonImmutable::now($invoice->restaurant->timezone ?? config('app.timezone'));

        if ($coupon->valid_from !== null && $now->lt($coupon->valid_from)) {
            throw ValidationException::withMessages(['coupon' => __('This coupon is not active yet.')]);
        }

        if ($coupon->valid_to !== null && $now->gt($coupon->valid_to)) {
            throw ValidationException::withMessages(['coupon' => __('This coupon has expired.')]);
        }

        if (bccomp((string) $invoice->subtotal, (string) $coupon->min_order, 2) < 0) {
            throw ValidationException::withMessages([
                'coupon' => __('This coupon needs a minimum order of :min.', ['min' => $coupon->min_order]),
            ]);
        }

        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            throw ValidationException::withMessages(['coupon' => __('This coupon has been fully redeemed.')]);
        }

        if ($coupon->first_visit_only && ! $isFirstVisit) {
            throw ValidationException::withMessages(['coupon' => __('This coupon is for first-time guests only.')]);
        }

        if (! $this->withinHappyHours($coupon, $now)) {
            throw ValidationException::withMessages(['coupon' => __('This coupon is only valid during happy hours.')]);
        }
    }

    /**
     * A coupon with no happy_hours applies any time. Otherwise now must fall in
     * one of its windows (matching day-of-week if the window lists days).
     */
    private function withinHappyHours(Coupon $coupon, CarbonImmutable $now): bool
    {
        $windows = $coupon->happy_hours;

        if (empty($windows)) {
            return true;
        }

        $isoDay = $now->dayOfWeekIso; // 1 (Mon) .. 7 (Sun)
        $time = $now->format('H:i');

        foreach ($windows as $window) {
            $days = $window['days'] ?? [];

            if ($days !== [] && ! in_array($isoDay, $days, true)) {
                continue;
            }

            if ($time >= ($window['start'] ?? '00:00') && $time <= ($window['end'] ?? '23:59')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The discount amount for this coupon against a subtotal — a percent coupon
     * is capped by max_discount, and no coupon can exceed the subtotal.
     */
    private function discountFor(Coupon $coupon, string $subtotal): string
    {
        $discount = $coupon->type === CouponType::Percent
            ? bcdiv(bcmul($subtotal, (string) $coupon->value, 4), '100', 2)
            : (string) $coupon->value;

        if ($coupon->type === CouponType::Percent && $coupon->max_discount !== null) {
            $discount = bccomp($discount, (string) $coupon->max_discount, 2) > 0
                ? (string) $coupon->max_discount
                : $discount;
        }

        // Never discount more than the bill.
        return bccomp($discount, $subtotal, 2) > 0 ? $subtotal : $discount;
    }
}
