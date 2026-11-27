<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

/** Quien tiene root pasa por Gate::before. Los permisos users.* gestionan solo usuarios de la propia empresa. */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo(Permission::UsersIndex->value);
    }

    public function view(User $user, User $model): bool
    {
        return $user->is($model) || ($this->viewAny($user) && $this->sameCompany($user, $model));
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo(Permission::UsersCreate->value);
    }

    public function update(User $user, User $model): bool
    {
        return $user->checkPermissionTo(Permission::UsersEdit->value) && $this->sameCompany($user, $model);
    }

    public function delete(User $user, User $model): bool
    {
        return ! $user->is($model)
            && $user->checkPermissionTo(Permission::UsersDestroy->value)
            && $this->sameCompany($user, $model);
    }

    private function sameCompany(User $user, User $model): bool
    {
        return $user->company_id === $model->company_id;
    }
}
