<?php

namespace App\Policies;

use App\Models\CatalogItem;
use App\Models\User;

/** Solo quien tiene el permiso root (Gate::before) edita los catálogos. Los ítems no se borran: se desactivan. */
class CatalogItemPolicy
{
    public function viewAny(User $user): bool
    {
        return false;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, CatalogItem $catalogItem): bool
    {
        return false;
    }
}
