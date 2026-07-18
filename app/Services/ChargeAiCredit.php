<?php

namespace App\Services;

use App\Enums\AiFeature;
use App\Exceptions\AiCreditsExhaustedException;
use App\Models\AiUsageLog;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Model;

/**
 * Meters AI usage against the plan's monthly credit allowance. The check runs
 * BEFORE a job is dispatched (so an exhausted tenant sees an upgrade prompt, not
 * a job that silently no-ops), and {@see record()} writes the ledger row after a
 * successful call.
 */
class ChargeAiCredit
{
    /**
     * @throws AiCreditsExhaustedException when this month's credits are spent.
     */
    public function ensureAvailable(Restaurant $restaurant): void
    {
        $limit = $restaurant->planLimit('ai_credits');

        if ($limit === null) {
            return; // unlimited
        }

        if ($this->usedThisMonth($restaurant) >= $limit) {
            throw new AiCreditsExhaustedException($limit);
        }
    }

    public function usedThisMonth(Restaurant $restaurant): int
    {
        return (int) AiUsageLog::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('created_at', '>=', now()->startOfMonth())
            ->sum('credits_charged');
    }

    /**
     * Record one metered call. Returns the ledger row.
     */
    public function record(
        Restaurant $restaurant,
        AiFeature $feature,
        string $model,
        int $tokensIn,
        int $tokensOut,
        ?Model $subject = null,
        int $credits = 1,
    ): AiUsageLog {
        return AiUsageLog::create([
            'restaurant_id' => $restaurant->id,
            'feature' => $feature,
            'model' => $model,
            'tokens_in' => $tokensIn,
            'tokens_out' => $tokensOut,
            'credits_charged' => $credits,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
        ]);
    }
}
