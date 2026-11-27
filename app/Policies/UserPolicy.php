<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

/**
 * Qué usuarios se gestionan lo decide User::managedCompanyIds() (permisos de alcance); qué se puede hacer,
 * los permisos root.user.*, users.* y operador.client.*. Los usuarios no se borran: se desactivan.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyPermissionOf(Permission::RootUserIndex, Permission::UsersIndex, Permission::ClientIndex);
    }

    public function view(User $user, User $model): bool
    {
        return $user->is($model) || ($this->viewAny($user) && $user->managesCompany($model->company_id));
    }

    public function create(User $user): bool
    {
        return $user->hasAnyPermissionOf(Permission::RootUserCreate, Permission::UsersCreate, Permission::ClientCreate);
    }

    public function update(User $user, User $model): bool
    {
        return $user->hasAnyPermissionOf(Permission::RootUserEdit, Permission::UsersEdit, Permission::ClientEdit)
            && $user->managesCompany($model->company_id);
    }

    /** Desactivar o reactivar. Nadie se desactiva a sí mismo (lo controla también la acción). */
    public function deactivate(User $user, User $model): bool
    {
        return ! $user->is($model)
            && $user->hasAnyPermissionOf(Permission::RootUserEdit, Permission::UsersDestroy, Permission::ClientEdit)
            && $user->managesCompany($model->company_id);
    }
}
