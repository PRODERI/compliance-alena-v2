<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Company;
use App\Models\User;

/** Con el permiso scope.assigned_companies (p. ej. el Oficial) solo se llega a las empresas asignadas. */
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

    private function reaches(User $user, Company $company): bool
    {
        if (! $user->checkPermissionTo(Permission::ScopeAssignedCompanies->value)) {
            return true;
        }

        return $user->assignedCompanies()->whereKey($company->getKey())->exists();
    }
}
