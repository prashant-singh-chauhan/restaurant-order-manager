<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when an action would push a tenant past its plan's ceiling. Carries the
 * resource and limit so the UI can show a specific upgrade prompt — a limit is
 * never a silent failure (spec §9).
 */
class PlanLimitException extends RuntimeException
{
    public function __construct(
        public readonly string $resource,
        public readonly int $limit,
        public readonly int $current = 0,
    ) {
        parent::__construct("Your plan allows up to {$limit} {$resource}. Upgrade to add more.");
    }
}
