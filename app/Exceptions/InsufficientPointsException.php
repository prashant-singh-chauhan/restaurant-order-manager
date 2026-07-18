<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A redemption would drive a loyalty balance below zero — never allowed.
 */
class InsufficientPointsException extends RuntimeException
{
    public function __construct(public readonly int $balance, public readonly int $requested)
    {
        parent::__construct("Cannot redeem {$requested} points — balance is only {$balance}.");
    }
}
