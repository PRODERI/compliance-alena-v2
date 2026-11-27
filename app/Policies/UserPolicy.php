<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

/** Root pasa por Gate::before. El Admin de cliente gestiona solo los usuarios de su empresa. */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(Permission::UsersIndex->value);
    }

    public function view(User $user, User $model): bool
    {
        return $user->is($model) || ($this->viewAny($user) && $this->sameCompany($user, $model));
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(Permission::UsersCreate->value);
    }

    public function update(User $user, User $model): bool
    {
        return $user->hasPermissionTo(Permission::UsersEdit->value) && $this->sameCompany($user, $model);
    }

    public function delete(User $user, User $model): bool
    {
        return ! $user->is($model)
            && $user->hasPermissionTo(Permission::UsersDestroy->value)
            && $this->sameCompany($user, $model);
    }

    private function sameCompany(User $user, User $model): bool
    {
        return $user->company_id === $model->company_id;
    }
}
