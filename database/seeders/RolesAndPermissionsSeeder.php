<?php

namespace Database\Seeders;

use App\Enums\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Idempotente y seguro para correr en cada despliegue:
 * - crea los permisos que el código verifica (enum Permission) que falten;
 * - crea los roles de database/seeders/data/roles.json que falten, con sus permisos iniciales
 *   (matriz de producción). Un rol que ya existe no se toca: sus permisos se administran en la app.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permission::cases() as $permission) {
            PermissionModel::findOrCreate($permission->value, 'web');
        }

        /** @var list<array{name: string, title: string, is_client_role: bool, permissions: list<string>}> $roles */
        $roles = json_decode((string) file_get_contents(database_path('seeders/data/roles.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach ($roles as $definition) {
            $role = Role::firstOrCreate(
                ['name' => $definition['name'], 'guard_name' => 'web'],
                ['title' => $definition['title'], 'is_client_role' => $definition['is_client_role']],
            );

            if ($role->wasRecentlyCreated) {
                $role->syncPermissions($definition['permissions']);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
