<?php

namespace App\Actions\ServiceRequests;

use App\Enums\ServiceRequestStatus;
use App\Models\ServiceRequest;
use App\Models\User;

/** "Devolver al inicio" (v1): vuelve a Pendiente, sin operador ni comentario, y avisa al cliente. */
class ResetRequest extends Operation
{
    public function handle(User $operator, ServiceRequest $request): ServiceRequest
    {
        $this->ensureTransition($request, ServiceRequestStatus::Pending);

        $request->update([
            'status' => ServiceRequestStatus::Pending,
            'user_operador_id' => null,
            'operador_to_customer_comment' => null,
        ]);

        $this->notifyClient($request);

        return $request;
    }
}
