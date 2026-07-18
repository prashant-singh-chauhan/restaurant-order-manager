<?php

namespace App\Enums;

/**
 * Status of an order round (a single "place order" from the guest or waiter).
 * Reception accepts or rejects the round; item-level prep is tracked separately
 * on order_items ({@see OrderItemStatus}).
 */
enum OrderStatus: string
{
    case Placed = 'placed';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
}
