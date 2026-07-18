<?php

namespace App\Actions;

use App\Enums\SessionStatus;
use App\Enums\TableStatus;
use App\Events\BillRequested;
use App\Models\TableSession;
use Illuminate\Validation\ValidationException;

/**
 * A table asks for the bill: the session moves to BillRequested, reception is
 * notified, and further order rounds are blocked (enforced in
 * PlaceOrderRoundAction via TableSession::isOpen()). Idempotent — a guest who
 * taps twice does not double-ring reception.
 */
class RequestBillAction
{
    public function handle(TableSession $session): TableSession
    {
        if ($session->status === SessionStatus::Closed) {
            throw ValidationException::withMessages(['session' => __('This tab is already closed.')]);
        }

        if ($session->status === SessionStatus::BillRequested) {
            return $session;
        }

        $session->update(['status' => SessionStatus::BillRequested]);
        $session->table?->update(['status' => TableStatus::BillRequested]);

        BillRequested::dispatch($session);

        return $session;
    }
}
