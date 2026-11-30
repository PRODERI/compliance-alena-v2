<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\ServiceRequestStatus;
use App\Models\ServiceRequest;
use App\Models\User;

/** Alcance por permisos (ServiceRequest::visibleTo). P5 agrega las acciones del operador. */
class ServiceRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyPermissionOf(Permission::ServiceRequests, Permission::OperatorService);
    }

    public function view(User $user, ServiceRequest $serviceRequest): bool
    {
        return ServiceRequest::query()->visibleTo($user)->whereKey($serviceRequest->getKey())->exists();
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo(Permission::ServiceRequests->value);
    }

    /** Corregir: quien crea solicitudes y la ve, mientras esté Pendiente o Rechazada (v1). */
    public function update(User $user, ServiceRequest $serviceRequest): bool
    {
        return in_array($serviceRequest->status, [ServiceRequestStatus::Pending, ServiceRequestStatus::Rejected], true)
            && $this->create($user)
            && $this->view($user, $serviceRequest);
    }

    public function cancel(User $user, ServiceRequest $serviceRequest): bool
    {
        return $serviceRequest->status->canTransitionTo(ServiceRequestStatus::CancelledByClient)
            && $this->create($user)
            && $this->view($user, $serviceRequest);
    }

    /** Tomar: quien opera solicitudes, sobre una pendiente sin operador de su alcance. */
    public function take(User $user, ServiceRequest $serviceRequest): bool
    {
        return $serviceRequest->status === ServiceRequestStatus::Pending
            && $serviceRequest->user_operador_id === null
            && $this->operates($user, $serviceRequest);
    }

    /** Gestionar (rechazar, cancelar, devolver, intensificar, cerrar, IA): la sin asignar o la propia. */
    public function operate(User $user, ServiceRequest $serviceRequest): bool
    {
        return $this->operates($user, $serviceRequest)
            && in_array($serviceRequest->user_operador_id, [null, $user->id], true);
    }

    /** Notas internas: las ve y las escribe quien opera solicitudes y ve esta; el cliente no. */
    public function viewInternalNotes(User $user, ServiceRequest $serviceRequest): bool
    {
        return $this->operates($user, $serviceRequest);
    }

    /** Leer las notas internas: quien las escribe y, sin poder editarlas, quien audita a los operadores. */
    public function readInternalNotes(User $user, ServiceRequest $serviceRequest): bool
    {
        return $this->operates($user, $serviceRequest)
            || ($user->checkPermissionTo(Permission::ServiceAudit->value) && $this->view($user, $serviceRequest));
    }

    public function viewHistory(User $user): bool
    {
        return $user->checkPermissionTo(Permission::ServiceHistory->value);
    }

    /** Auditoría de operadores: solo lectura. */
    public function audit(User $user): bool
    {
        return $user->checkPermissionTo(Permission::ServiceAudit->value);
    }

    private function operates(User $user, ServiceRequest $serviceRequest): bool
    {
        return $user->checkPermissionTo(Permission::OperatorService->value) && $this->view($user, $serviceRequest);
    }
}
