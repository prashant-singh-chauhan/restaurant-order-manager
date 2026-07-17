<?php

namespace App\Enums;

/**
 * Lifecycle of a physical table. Drives the reception board colours (Phase 5)
 * and gates guest ordering (Phase 4).
 */
enum TableStatus: string
{
    case Free = 'free';
    case Occupied = 'occupied';
    case BillRequested = 'bill_requested';
    case NeedsCleaning = 'needs_cleaning';
}
