<?php

namespace App\Actions\ServiceRequests;

use App\Enums\ServiceRequestStatus;
use App\Models\ServiceRequest;
use Illuminate\Validation\ValidationException;

/** El cliente cancela una solicitud que nadie ha tomado (v1: acción "cancelar" de Mis solicitudes). */
class CancelByClient
{
    public function handle(ServiceRequest $request): ServiceRequest
    {
        if (! $request->status->canTransitionTo(ServiceRequestStatus::CancelledByClient)) {
            throw ValidationException::withMessages(['status' => 'Solo se cancelan solicitudes pendientes o rechazadas.']);
        }

        $request->update(['status' => ServiceRequestStatus::CancelledByClient]);

        return $request;
    }
}
