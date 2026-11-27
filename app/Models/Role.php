<?php

namespace App\Models;

use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Rol configurable desde la aplicación. `is_client_role` marca los roles que se asignan a usuarios de
 * empresas cliente (en producción, Admin y Standard).
 *
 * @property string|null $title
 * @property bool $is_client_role
 */
class Role extends SpatieRole
{
    protected function casts(): array
    {
        return [
            'is_client_role' => 'boolean',
        ];
    }

    public function displayName(): string
    {
        return $this->title ?: $this->name;
    }
}
