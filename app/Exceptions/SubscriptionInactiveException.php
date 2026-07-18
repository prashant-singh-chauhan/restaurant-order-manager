<?php

namespace App\Exceptions;

use App\Enums\SubscriptionStatus;
use RuntimeException;

/**
 * Thrown when a write is attempted on a tenant whose subscription is past due
 * (soft-lock) or canceled (read-only). Carries the status so callers can show the
 * right message and CTA.
 */
class SubscriptionInactiveException extends RuntimeException
{
    public function __construct(public readonly SubscriptionStatus $status)
    {
        $message = $status === SubscriptionStatus::PastDue
            ? 'Your subscription payment is past due. Please update billing to continue.'
            : 'Your subscription is inactive. The account is read-only until you resubscribe.';

        parent::__construct($message);
    }
}
