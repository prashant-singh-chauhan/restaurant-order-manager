<?php

namespace App\Enums;

/**
 * Kitchen/bar prep lifecycle of a single ordered line item, driving the KDS
 * (Phase 5). Voided is terminal and audited.
 */
enum OrderItemStatus: string
{
    case Placed = 'placed';
    case Accepted = 'accepted';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Served = 'served';
    case Voided = 'voided';

    /**
     * The states this one may legally move to. Voiding is allowed from any
     * non-terminal state; Served and Voided are terminal.
     *
     * @return array<int, self>
     */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Placed => [self::Accepted, self::Voided],
            self::Accepted => [self::Preparing, self::Voided],
            self::Preparing => [self::Ready, self::Voided],
            self::Ready => [self::Served, self::Voided],
            self::Served, self::Voided => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedNext(), true);
    }
}
