<?php

namespace App\Enums;

enum InvoiceStatus: string
{
    case Unpaid = 'unpaid';
    case PendingPayment = 'pending_payment'; // partially collected — a split is mid-way
    case Paid = 'paid';
    case Refunded = 'refunded';
}
