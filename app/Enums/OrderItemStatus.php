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
}
