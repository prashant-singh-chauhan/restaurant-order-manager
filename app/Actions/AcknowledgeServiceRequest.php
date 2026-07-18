<?php

namespace App\Actions;

use App\Enums\ServiceRequestStatus;
use App\Models\ServiceRequest;
use App\Models\User;

/**
 * Staff acknowledges a pending service request (silences the reception alert).
 */
class AcknowledgeServiceRequest
{
    public function handle(ServiceRequest $request, User $staff): ServiceRequest
    {
        $request->update([
            'status' => ServiceRequestStatus::Acknowledged,
            'acknowledged_by' => $staff->id,
            'acknowledged_at' => now(),
        ]);

        return $request;
    }
}
