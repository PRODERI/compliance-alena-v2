<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

/** Solo quien tiene el permiso root (Gate::before) administra roles y permisos. */
class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return false;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Role $role): bool
    {
        return false;
    }

    public function delete(User $user, Role $role): bool
    {
        return false;
    }
}
