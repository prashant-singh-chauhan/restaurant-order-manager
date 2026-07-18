<?php

namespace App\Actions;

use App\Enums\SessionStatus;
use App\Events\BillRequested;
use App\Models\TableSession;
use Illuminate\Validation\ValidationException;

/**
 * A table asks for the bill: the session moves to BillRequested, reception is
 * notified, and further order rounds are blocked (enforced in
 * PlaceOrderRoundAction via TableSession::isOpen()).
 */
class RequestBillAction
{
    public function handle(TableSession $session): TableSession
    {
        if ($session->status === SessionStatus::Closed) {
            throw ValidationException::withMessages(['session' => __('This tab is already closed.')]);
        }

        $session->update(['status' => SessionStatus::BillRequested]);

        BillRequested::dispatch($session);

        return $session;
    }
}
