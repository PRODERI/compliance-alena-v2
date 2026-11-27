<?php

namespace App\Policies\Support;

use App\Enums\Permission;
use App\Models\Support\CannedResponse;
use App\Models\Support\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Categorías y respuestas predefinidas de soporte: las administra quien tiene support.settings.
 * Una categoría con tickets no se borra (se desactiva).
 */
class SupportSettingsPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo(Permission::SupportSettings->value);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Model $record): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, Model $record): bool
    {
        if ($record instanceof Category && $record->tickets()->exists()) {
            return false;
        }

        return $this->viewAny($user) && ($record instanceof Category || $record instanceof CannedResponse);
    }
}
