<?php

namespace App\Actions\ServiceRequests;

use App\Enums\ServiceRequestStatus;
use App\Models\ServiceRequest;
use App\Models\User;

/**
 * Rechazar una solicitud pendiente con su motivo (v1: "Rechazar solicitud"). Queda a nombre de quien la rechazó:
 * la ve en su bandeja En proceso mientras el cliente la corrige y, al corregirla, vuelve a él.
 */
class RejectRequest extends Operation
{
    public function handle(User $operator, ServiceRequest $request, string $reason): ServiceRequest
    {
        $this->ensureTransition($request, ServiceRequestStatus::Rejected);

        $request->forceFill([
            'status' => ServiceRequestStatus::Rejected,
            'user_operador_id' => $operator->id,
            'rejected_at' => now(),
            'rejection_reminders_sent' => 0,
            'rejection_last_reminder_at' => null,
            'operador_to_customer_comment' => trim(strip_tags($reason)),
        ])->save();

        $this->notifyClient($request);

        return $request;
    }
}
