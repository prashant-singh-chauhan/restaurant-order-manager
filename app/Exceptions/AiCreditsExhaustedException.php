<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The tenant has spent its monthly AI credit allowance. Surfaced as an upgrade
 * prompt — never a silent no-op (guide Round 9 rule 2).
 */
class AiCreditsExhaustedException extends RuntimeException
{
    public function __construct(public readonly int $limit)
    {
        parent::__construct("You've used all {$limit} AI credits this month. Upgrade for more.");
    }
}
