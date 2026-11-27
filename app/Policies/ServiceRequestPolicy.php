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

    public function viewHistory(User $user): bool
    {
        return $user->checkPermissionTo(Permission::ServiceHistory->value);
    }
}
