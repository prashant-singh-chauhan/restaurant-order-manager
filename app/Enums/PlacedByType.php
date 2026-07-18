<?php

namespace App\Enums;

/**
 * Which channel placed an order round. Both flow through the same
 * PlaceOrderRoundAction into the same session — one unified bill.
 */
enum PlacedByType: string
{
    case Guest = 'guest';
    case Waiter = 'waiter';
}
