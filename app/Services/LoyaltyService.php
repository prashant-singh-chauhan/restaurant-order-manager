<?php

namespace App\Services;

use App\Enums\LoyaltyTier;
use App\Enums\LoyaltyTransactionType;
use App\Exceptions\InsufficientPointsException;
use App\Models\Invoice;
use App\Models\LoyaltyAccount;
use App\Models\LoyaltyTransaction;
use Illuminate\Support\Facades\DB;

/**
 * The loyalty ledger engine. Every balance change goes through {@see record()}
 * under a row lock, which computes `balance_after` and re-derives the tier — so
 * the ledger is consistent under concurrent settlements and can never go negative.
 */
class LoyaltyService
{
    /** Default: ₹10 spent = 1 point (overridable per restaurant). */
    private const DEFAULT_RUPEES_PER_POINT = 10;

    /**
     * Award points for a settled invoice, if the plan includes loyalty and the
     * tab carries a guest phone. Idempotent per invoice.
     */
    public function earnFor(Invoice $invoice): ?LoyaltyTransaction
    {
        $restaurant = $invoice->restaurant;

        if (! $restaurant->hasFeature('loyalty')) {
            return null;
        }

        $phone = $invoice->session?->guest_phone;

        if (blank($phone)) {
            return null;
        }

        // Already earned for this invoice? (settlement can be retried.)
        $already = LoyaltyTransaction::withoutGlobalScopes()
            ->where('invoice_id', $invoice->id)
            ->where('type', LoyaltyTransactionType::Earn->value)
            ->exists();

        if ($already) {
            return null;
        }

        $rate = max(1, (int) ($restaurant->settings['loyalty_rupees_per_point'] ?? self::DEFAULT_RUPEES_PER_POINT));
        $points = intdiv((int) floor((float) $invoice->total), $rate);

        if ($points <= 0) {
            return null;
        }

        $account = LoyaltyAccount::firstOrCreate(
            ['restaurant_id' => $restaurant->id, 'phone' => $phone],
        );

        return $this->record($account, LoyaltyTransactionType::Earn, $points, $invoice->id);
    }

    /**
     * Redeem points from an account. Throws rather than ever going negative.
     *
     * @throws InsufficientPointsException
     */
    public function redeem(LoyaltyAccount $account, int $points, ?int $invoiceId = null): LoyaltyTransaction
    {
        return $this->record($account, LoyaltyTransactionType::Redeem, $points, $invoiceId);
    }

    /**
     * Apply a signed change under a row lock: earn adds, redeem subtracts. Writes
     * the ledger row with balance_after and re-derives the tier from lifetime points.
     */
    private function record(
        LoyaltyAccount $account,
        LoyaltyTransactionType $type,
        int $magnitude,
        ?int $invoiceId = null,
        ?string $note = null,
    ): LoyaltyTransaction {
        $magnitude = abs($magnitude);

        return DB::transaction(function () use ($account, $type, $magnitude, $invoiceId, $note): LoyaltyTransaction {
            $locked = LoyaltyAccount::withoutGlobalScopes()->whereKey($account->id)->lockForUpdate()->firstOrFail();

            $delta = $type === LoyaltyTransactionType::Redeem ? -$magnitude : $magnitude;
            $newBalance = $locked->points + $delta;

            if ($newBalance < 0) {
                throw new InsufficientPointsException($locked->points, $magnitude);
            }

            $locked->points = $newBalance;

            if ($type === LoyaltyTransactionType::Earn) {
                $locked->lifetime_points += $magnitude;
                $locked->tier = LoyaltyTier::forLifetimePoints($locked->lifetime_points);
            }

            $locked->save();

            return LoyaltyTransaction::create([
                'restaurant_id' => $locked->restaurant_id,
                'loyalty_account_id' => $locked->id,
                'type' => $type,
                'points' => $delta,
                'balance_after' => $newBalance,
                'invoice_id' => $invoiceId,
                'note' => $note,
            ]);
        });
    }
}
