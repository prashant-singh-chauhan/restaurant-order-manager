<?php

namespace App\Actions;

use App\Enums\ServiceRequestStatus;
use App\Enums\ServiceRequestType;
use App\Events\ServiceRequested;
use App\Models\ServiceRequest;
use App\Models\TableSession;

/**
 * A guest taps a service button (call waiter, water, cutlery, cleanup); the
 * reception board lights up in real time.
 */
class RequestService
{
    public function handle(TableSession $session, ServiceRequestType $type): ServiceRequest
    {
        $request = ServiceRequest::create([
            'restaurant_id' => $session->restaurant_id,
            'session_id' => $session->id,
            'table_id' => $session->table_id,
            'type' => $type,
            'status' => ServiceRequestStatus::Pending,
        ]);

        ServiceRequested::dispatch($request);

        return $request;
    }
}
