<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\Company;
use App\Models\User;

/** El Oficial de Cumplimiento solo llega a las empresas que tiene asignadas. */
class CompanyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(Permission::ClientIndex->value);
    }

    public function view(User $user, Company $company): bool
    {
        return $this->viewAny($user) && $this->reaches($user, $company);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(Permission::ClientCreate->value);
    }

    public function update(User $user, Company $company): bool
    {
        return $user->hasPermissionTo(Permission::ClientEdit->value) && $this->reaches($user, $company);
    }

    private function reaches(User $user, Company $company): bool
    {
        if (! $user->hasRoleName(RoleName::ComplianceOfficer)) {
            return true;
        }

        return $user->assignedCompanies()->whereKey($company->getKey())->exists();
    }
}
