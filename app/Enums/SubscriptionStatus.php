<?php

namespace App\Enums;

enum SubscriptionStatus: string
{
    case Trialing = 'trialing';
    case Active = 'active';
    case PastDue = 'past_due';   // soft-lock: recoverable by paying
    case Canceled = 'canceled';  // read-only: terminal

    /**
     * Whether the tenant may still operate (take orders, create resources).
     */
    public function isOperational(): bool
    {
        return match ($this) {
            self::Trialing, self::Active => true,
            self::PastDue, self::Canceled => false,
        };
    }
}
