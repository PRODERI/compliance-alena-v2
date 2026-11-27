<?php

use App\Enums\RoleName;
use App\Models\Company;
use App\Models\ServiceRequest;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

use function Pest\Laravel\seed;

/**
 * Dos empresas; en la A, dos usuarios Standard con una solicitud cada uno; en la B, uno.
 *
 * @return array{companyA: Company, companyB: Company, standardA: User, ownA: ServiceRequest, colleagueA: ServiceRequest, fromB: ServiceRequest}
 */
function visibilityScenario(): array
{
    seed(RolesAndPermissionsSeeder::class);

    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();
    $standardA = User::factory()->for($companyA)->withRole(RoleName::Standard)->create();
    $otherA = User::factory()->for($companyA)->withRole(RoleName::Standard)->create();
    $standardB = User::factory()->for($companyB)->withRole(RoleName::Standard)->create();

    return [
        'companyA' => $companyA,
        'companyB' => $companyB,
        'standardA' => $standardA,
        'ownA' => ServiceRequest::factory()->for($standardA)->create(),
        'colleagueA' => ServiceRequest::factory()->for($otherA)->create(),
        'fromB' => ServiceRequest::factory()->for($standardB)->create(),
    ];
}

/** @return list<string> */
function visibleIds(User $user): array
{
    return ServiceRequest::query()->visibleTo($user)->pluck('id')->sort()->values()->all();
}

/** @return list<string> */
function idsOf(ServiceRequest ...$requests): array
{
    return collect($requests)->pluck('id')->sort()->values()->all();
}

it('Standard solo ve sus solicitudes', function () {
    $s = visibilityScenario();

    expect(visibleIds($s['standardA']))->toBe(idsOf($s['ownA']));
});

it('Admin ve las de su empresa', function () {
    $s = visibilityScenario();
    $admin = User::factory()->for($s['companyA'])->withRole(RoleName::Admin)->create();

    expect(visibleIds($admin))->toBe(idsOf($s['ownA'], $s['colleagueA']));
});

it('Oficial ve solo las de sus empresas asignadas', function () {
    $s = visibilityScenario();
    $officer = User::factory()->withRole(RoleName::ComplianceOfficer)->create();
    $officer->assignedCompanies()->attach($s['companyB']);

    expect(visibleIds($officer))->toBe(idsOf($s['fromB']));
});

it('Operador, soporte administrativo y Root ven todas', function (RoleName $role) {
    $s = visibilityScenario();
    $user = User::factory()->withRole($role)->create();

    expect(visibleIds($user))->toBe(idsOf($s['ownA'], $s['colleagueA'], $s['fromB']));
})->with([RoleName::Operator, RoleName::SupportAdmin, RoleName::Root]);

it('Empleados no ven solicitudes', function () {
    visibilityScenario();
    $employee = User::factory()->withRole(RoleName::Employees)->create();

    expect(visibleIds($employee))->toBe([]);
});

it('la policy aplica el mismo alcance', function () {
    $s = visibilityScenario();

    expect($s['standardA']->can('view', $s['ownA']))->toBeTrue()
        ->and($s['standardA']->can('view', $s['fromB']))->toBeFalse()
        ->and($s['standardA']->can('create', ServiceRequest::class))->toBeTrue();
});

it('el historial exige su permiso propio', function () {
    seed(RolesAndPermissionsSeeder::class);
    $root = User::factory()->withRole(RoleName::Root)->create();
    $operator = User::factory()->withRole(RoleName::Operator)->create();

    expect($root->can('viewHistory', ServiceRequest::class))->toBeTrue()
        ->and($operator->can('viewHistory', ServiceRequest::class))->toBeFalse();

    $operator->givePermissionTo('service.history');

    expect($operator->fresh()?->can('viewHistory', ServiceRequest::class))->toBeTrue();
});
