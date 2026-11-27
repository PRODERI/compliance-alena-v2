<?php

namespace Database\Seeders;

use App\Enums\Permission;
use App\Enums\RoleName;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Única fuente de roles y permisos, desde los enums. Idempotente: se puede correr en cada despliegue.
 * Sincroniza los permisos de cada rol con RoleName::permissions(); no borra roles ni permisos que no
 * conozca (los reporta para que una persona decida).
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permission::cases() as $permission) {
            PermissionModel::findOrCreate($permission->value, 'web');
        }

        foreach (RoleName::cases() as $roleName) {
            Role::findOrCreate($roleName->value, 'web')
                ->syncPermissions(array_map(fn (Permission $p) => $p->value, $roleName->permissions()));
        }

        $unknownRoles = Role::query()->whereNotIn('name', array_column(RoleName::cases(), 'value'))->pluck('name');
        $unknownPermissions = PermissionModel::query()->whereNotIn('name', array_column(Permission::cases(), 'value'))->pluck('name');

        if ($unknownRoles->isNotEmpty() || $unknownPermissions->isNotEmpty()) {
            $this->command?->warn('Roles o permisos que no están en los enums (no se tocaron): '
                .$unknownRoles->merge($unknownPermissions)->implode(', '));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
