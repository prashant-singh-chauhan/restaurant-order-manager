<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Splits a bill total into shares without ever losing or minting a paisa. All
 * arithmetic is bcmath (money is never a float); the equal split parks the
 * rounding remainder on the first share so the shares always sum to the total.
 * "By item" and "custom" both arrive as pre-computed shares and are validated
 * through {@see assertCoversTotal}.
 */
class SplitBillCalculator
{
    /**
     * Divide a total into N equal shares, remainder on the first.
     *
     * @return array<int, string>
     */
    public function equal(string $total, int $ways): array
    {
        if ($ways < 1) {
            throw new InvalidArgumentException('A bill must be split at least one way.');
        }

        $base = bcdiv($total, (string) $ways, 2);
        $shares = array_fill(0, $ways, $base);

        // Whatever the even division dropped goes onto the first share.
        $shares[0] = bcadd($base, bcsub($total, bcmul($base, (string) $ways, 2), 2), 2);

        return $shares;
    }

    /**
     * Every custom / by-item split must account for exactly the bill total —
     * no under- or over-collection slips through.
     *
     * @param  array<int, string>  $shares
     */
    public function assertCoversTotal(string $total, array $shares): void
    {
        $sum = array_reduce($shares, fn (string $carry, string $share): string => bcadd($carry, $share, 2), '0.00');

        if (bccomp($sum, $total, 2) !== 0) {
            throw ValidationException::withMessages([
                'shares' => __('The split of :sum does not add up to the bill total of :total.', [
                    'sum' => $sum,
                    'total' => $total,
                ]),
            ]);
        }
    }
}
