<?php

namespace App\Actions\ServiceRequests;

use App\Enums\ServiceRequestStatus;
use App\Models\ServiceRequest;
use App\Models\User;

/** Rechazar una solicitud pendiente con su motivo; el cliente puede corregirla (v1: "Rechazar solicitud"). */
class RejectRequest extends Operation
{
    public function handle(User $operator, ServiceRequest $request, string $reason): ServiceRequest
    {
        $this->ensureTransition($request, ServiceRequestStatus::Rejected);

        $request->update([
            'status' => ServiceRequestStatus::Rejected,
            'operador_to_customer_comment' => trim(strip_tags($reason)),
        ]);

        $this->notifyClient($request);

        return $request;
    }
}
