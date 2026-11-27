<?php

namespace App\Actions\ServiceRequests;

use App\Enums\ServiceRequestStatus;
use App\Models\ServiceRequest;
use App\Models\User;

/** El operador cancela una solicitud con su motivo (v1: "cancelar" en las bandejas y en Gestionar). */
class CancelByOperator extends Operation
{
    public function handle(User $operator, ServiceRequest $request, string $reason): ServiceRequest
    {
        $this->ensureTransition($request, ServiceRequestStatus::Cancelled);

        $request->update([
            'status' => ServiceRequestStatus::Cancelled,
            'operador_to_customer_comment' => trim(strip_tags($reason)),
            'user_operador_id' => $request->user_operador_id ?? $operator->id,
        ]);

        $this->notifyClient($request);

        return $request;
    }
}
