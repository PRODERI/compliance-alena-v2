<?php

namespace App\Actions\ServiceRequests;

use App\Enums\ServiceRequestStatus;
use App\Models\ServiceRequest;
use App\Models\User;

/**
 * Pasar a Debida Diligencia Intensificada con motivo y documentos que se piden al cliente (v1: "Gestionar"
 * → Intensificada). Si ya estaba intensificada, solo actualiza los datos (como v1).
 */
class IntensifyRequest extends Operation
{
    /** @param  array{comment?: string|null, intensified_reason?: string|null, ddi_requested_docs?: string|null}  $data */
    public function handle(User $operator, ServiceRequest $request, array $data): ServiceRequest
    {
        if ($request->status !== ServiceRequestStatus::Intensified) {
            $this->ensureTransition($request, ServiceRequestStatus::Intensified);
        }

        $request->update([
            'status' => ServiceRequestStatus::Intensified,
            'operador_to_customer_comment' => $data['comment'] ?? $request->operador_to_customer_comment,
            'intensified_at' => $request->intensified_at ?? now(),
            'intensified_reason' => $data['intensified_reason'] ?? $request->intensified_reason,
            'ddi_requested_docs' => $data['ddi_requested_docs'] ?? $request->ddi_requested_docs,
        ]);

        $this->notifyClient($request);

        return $request;
    }
}
