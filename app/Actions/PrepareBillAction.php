<?php

namespace App\Actions;

use App\Contracts\PaymentGateway;
use App\Models\Invoice;

/**
 * Pre-creates the gateway order at bill-request time (not at pay time), so the
 * guest checkout opens with zero server round-trips. Idempotent: an invoice
 * already carrying an order id is returned untouched, so re-requesting the bill
 * never mints a second order.
 */
class PrepareBillAction
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    public function handle(Invoice $invoice): Invoice
    {
        if ($invoice->gateway_order_id) {
            return $invoice;
        }

        $orderId = $this->gateway->createOrder($invoice);

        $invoice->update(['gateway_order_id' => $orderId]);

        return $invoice;
    }
}
