<?php

namespace App\Actions\ServiceRequests;

use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Notas internas de la solicitud (columna operador_comment de v1). Solo las escribe y las ve quien la
 * gestiona: no van al cliente, a los correos, al webhook ni al historial de actividad que ve el cliente.
 */
class SaveInternalNotes
{
    public function handle(User $operator, ServiceRequest $request, ?string $notes): ServiceRequest
    {
        if (! Gate::forUser($operator)->allows('viewInternalNotes', $request)) {
            throw new AuthorizationException;
        }

        $notes = trim((string) $notes);
        $request->operador_comment = $notes === '' ? null : $notes;

        if ($request->isDirty('operador_comment')) {
            $request->saveQuietly();
        }

        return $request;
    }
}
