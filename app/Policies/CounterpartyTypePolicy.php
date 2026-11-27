<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\CounterpartyType;
use App\Models\User;

/** Los tipos de contraparte no se borran (se desactivan): sus nombres están guardados en las solicitudes. */
class CounterpartyTypePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo(Permission::CounterpartyTypesIndex->value);
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo(Permission::CounterpartyTypesCreate->value);
    }

    public function update(User $user, CounterpartyType $counterpartyType): bool
    {
        return $user->checkPermissionTo(Permission::CounterpartyTypesEdit->value);
    }

    public function delete(User $user, CounterpartyType $counterpartyType): bool
    {
        return false;
    }
}
