<?php

namespace App\Services;

use App\Exceptions\SubscriptionInactiveException;
use App\Models\Restaurant;

/**
 * The single guard for "may this tenant still operate?". Called from write
 * actions so a lapsed subscription blocks new activity at the action layer, not
 * just in the UI.
 */
class SubscriptionGate
{
    /**
     * @throws SubscriptionInactiveException when the subscription is past_due or canceled.
     */
    public function ensureOperational(Restaurant $restaurant): void
    {
        if (! $restaurant->subscriptionAllowsWrites()) {
            throw new SubscriptionInactiveException($restaurant->subscription->status);
        }
    }
}
