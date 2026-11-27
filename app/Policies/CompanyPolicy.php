<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Company;
use App\Models\User;

/** Alcance según Company::visibleTo (el Oficial solo llega a sus empresas asignadas). */
class CompanyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo(Permission::ClientIndex->value);
    }

    public function view(User $user, Company $company): bool
    {
        return $this->viewAny($user) && $this->reaches($user, $company);
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo(Permission::ClientCreate->value);
    }

    public function update(User $user, Company $company): bool
    {
        return $user->checkPermissionTo(Permission::ClientEdit->value) && $this->reaches($user, $company);
    }

    public function delete(User $user, Company $company): bool
    {
        return false;
    }

    private function reaches(User $user, Company $company): bool
    {
        return Company::query()->visibleTo($user)->whereKey($company->getKey())->exists();
    }
}
