<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ServiceRequest;
use App\Models\User;

/** Base del P2: alcance de datos por rol. P4 y P5 agregan las acciones del flujo. */
class ServiceRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyPermission([Permission::ServiceRequests->value, Permission::OperatorService->value]);
    }

    public function view(User $user, ServiceRequest $serviceRequest): bool
    {
        return ServiceRequest::query()->visibleTo($user)->whereKey($serviceRequest->getKey())->exists();
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo(Permission::ServiceRequests->value);
    }

    public function viewHistory(User $user): bool
    {
        return $user->checkPermissionTo(Permission::ServiceHistory->value);
    }
}
