<?php

use App\Enums\Permission;
use App\Enums\RoleName;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Role;

use function Pest\Laravel\seed;

beforeEach(fn () => seed(RolesAndPermissionsSeeder::class));

it('crea todos los roles y permisos de los enums', function () {
    expect(Role::count())->toBe(count(RoleName::cases()))
        ->and(Spatie\Permission\Models\Permission::count())->toBe(count(Permission::cases()));
});

it('es idempotente', function () {
    seed(RolesAndPermissionsSeeder::class);

    expect(Role::count())->toBe(count(RoleName::cases()))
        ->and(Role::findByName('Admin')->permissions)->toHaveCount(count(RoleName::Admin->permissions()));
});

it('replica la matriz rol → permiso de producción', function (RoleName $role, array $expected) {
    $actual = Role::findByName($role->value)->permissions->pluck('name')->sort()->values()->all();

    expect($actual)->toBe(collect($expected)->sort()->values()->all());
})->with([
    'Standard' => [RoleName::Standard, ['service.report', 'service.requests', 'service.statistics']],
    'Operador' => [RoleName::Operator, ['operador.service']],
    'Empleados' => [RoleName::Employees, ['empleados.actas.create', 'empleados.actas.delete', 'empleados.actas.edit', 'empleados.actas.index']],
    'Admin' => [RoleName::Admin, ['admin', 'root.user.index', 'service.report', 'service.requests', 'service.statistics', 'users.create', 'users.destroy', 'users.edit', 'users.index']],
    'Oficial' => [RoleName::ComplianceOfficer, ['Oficial de Cumplimiento', 'empleados.actas.create', 'empleados.actas.delete', 'empleados.actas.edit', 'empleados.actas.index', 'operador.client.index', 'operador.service', 'service.report', 'service.statistics']],
]);

it('da a Root el permiso del historial de solicitudes', function () {
    expect(Role::findByName('Root')->hasPermissionTo(Permission::ServiceHistory->value))->toBeTrue()
        ->and(Role::findByName('Operador')->hasPermissionTo(Permission::ServiceHistory->value))->toBeFalse();
});

it('no toca roles que no conoce', function () {
    Role::create(['name' => 'Contador', 'guard_name' => 'web']);

    seed(RolesAndPermissionsSeeder::class);

    expect(Role::where('name', 'Contador')->exists())->toBeTrue();
});
