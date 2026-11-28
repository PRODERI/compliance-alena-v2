<?php

use App\Enums\Permission;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Permission as PermissionModel;

use function Pest\Laravel\seed;

beforeEach(fn () => seed(RolesAndPermissionsSeeder::class));

it('crea los permisos que el código verifica y los roles iniciales', function () {
    expect(PermissionModel::count())->toBe(count(Permission::cases()))
        ->and(Role::pluck('name')->sort()->values()->all())->toBe([
            'Admin', 'Empleados', 'Oficial de Cumplimiento', 'Operador', 'Root', 'Standard', 'acoficum', 'soporte_administrativo',
        ]);
});

it('replica la matriz rol → permiso de producción', function (string $role, array $expected) {
    $actual = Role::findByName($role)->permissions->pluck('name')->sort()->values()->all();

    expect($actual)->toBe(collect($expected)->sort()->values()->all());
})->with([
    'Standard' => ['Standard', ['service.report', 'service.requests', 'service.statistics']],
    'Operador' => ['Operador', ['operador.service', 'service.notify.new', 'service.scope.all']],
    'Empleados' => ['Empleados', ['empleados.actas.create', 'empleados.actas.delete', 'empleados.actas.edit', 'empleados.actas.index']],
    'Admin' => ['Admin', ['admin', 'service.report', 'service.requests', 'service.scope.company', 'service.statistics', 'users.create', 'users.destroy', 'users.edit', 'users.index']],
    'Oficial' => ['Oficial de Cumplimiento', ['Oficial de Cumplimiento', 'empleados.actas.create', 'empleados.actas.delete', 'empleados.actas.edit', 'empleados.actas.index', 'operador.client.index', 'operador.service', 'scope.assigned_companies', 'service.history', 'service.report', 'service.requests', 'service.statistics', 'users.create', 'users.edit', 'users.index']],
]);

it('no pisa los permisos editados desde la aplicación', function () {
    $operator = Role::findByName('Operador');
    $operator->givePermissionTo('service.history');
    $operator->revokePermissionTo('service.scope.all');

    seed(RolesAndPermissionsSeeder::class);

    expect(Role::findByName('Operador')->permissions->pluck('name')->sort()->values()->all())
        ->toBe(['operador.service', 'service.history', 'service.notify.new']);
});

it('no recrea ni toca roles creados o renombrados en la aplicación', function () {
    Role::create(['name' => 'Auditor externo', 'guard_name' => 'web', 'title' => 'Auditor']);

    seed(RolesAndPermissionsSeeder::class);

    expect(Role::where('name', 'Auditor externo')->value('title'))->toBe('Auditor')
        ->and(Role::count())->toBe(9);
});

it('da a Root el permiso del historial de solicitudes', function () {
    expect(Role::findByName('Root')->hasPermissionTo(Permission::ServiceHistory->value))->toBeTrue()
        ->and(Role::findByName('Operador')->hasPermissionTo(Permission::ServiceHistory->value))->toBeFalse();
});
