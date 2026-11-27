<?php

namespace App\Policies;

use App\Models\ClientDataView;
use App\Models\User;

/** Las vistas por cliente exponen datos fuera de la aplicación: solo las administra quien tiene root (Gate::before). */
class ClientDataViewPolicy
{
    public function viewAny(User $user): bool
    {
        return false;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ClientDataView $view): bool
    {
        return false;
    }

    public function delete(User $user, ClientDataView $view): bool
    {
        return false;
    }
}
