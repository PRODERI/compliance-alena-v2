<?php

use App\Enums\RoleName;
use App\Models\Company;
use App\Models\MeetingDocument;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

use function Pest\Laravel\seed;

beforeEach(fn () => seed(RolesAndPermissionsSeeder::class));

describe('actas', function () {
    it('un empleado gestiona sus actas pero no las ajenas', function () {
        $owner = User::factory()->withRole(RoleName::Employees)->create();
        $other = User::factory()->withRole(RoleName::Employees)->create();
        $acta = MeetingDocument::factory()->for($owner)->create();

        expect($owner->can('view', $acta))->toBeTrue()
            ->and($owner->can('update', $acta))->toBeTrue()
            ->and($owner->can('delete', $acta))->toBeTrue()
            ->and($other->can('view', $acta))->toBeFalse()
            ->and($other->can('update', $acta))->toBeFalse()
            ->and($other->can('delete', $acta))->toBeFalse();
    });

    it('can_view_all_actas da acceso a todas', function () {
        $acta = MeetingDocument::factory()->create();
        $user = User::factory()->withRole(RoleName::Employees)->create(['can_view_all_actas' => true]);

        expect($user->can('view', $acta))->toBeTrue();
    });

    it('sin permiso de actas no se ve ninguna', function () {
        $standard = User::factory()->withRole(RoleName::Standard)->create(['can_view_all_actas' => true]);

        expect($standard->can('viewAny', MeetingDocument::class))->toBeFalse()
            ->and($standard->can('view', MeetingDocument::factory()->create()))->toBeFalse();
    });
});

describe('clientes', function () {
    it('el Oficial solo llega a sus empresas asignadas', function () {
        $assigned = Company::factory()->create();
        $other = Company::factory()->create();
        $officer = User::factory()->withRole(RoleName::ComplianceOfficer)->create();
        $officer->assignedCompanies()->attach($assigned);

        expect($officer->can('view', $assigned))->toBeTrue()
            ->and($officer->can('view', $other))->toBeFalse()
            ->and($officer->can('create', Company::class))->toBeFalse();
    });

    it('soporte administrativo gestiona cualquier cliente', function () {
        $user = User::factory()->withRole(RoleName::SupportAdmin)->create();

        expect($user->can('update', Company::factory()->create()))->toBeTrue();
    });
});

describe('usuarios', function () {
    it('el Admin gestiona solo los usuarios de su empresa y no se borra a sí mismo', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $colleague = User::factory()->for($admin->company)->create();
        $stranger = User::factory()->create();

        expect($admin->can('update', $colleague))->toBeTrue()
            ->and($admin->can('delete', $colleague))->toBeTrue()
            ->and($admin->can('update', $stranger))->toBeFalse()
            ->and($admin->can('delete', $admin))->toBeFalse();
    });

    it('Root puede todo por Gate::before', function () {
        $root = User::factory()->withRole(RoleName::Root)->create();

        expect($root->can('update', User::factory()->create()))->toBeTrue()
            ->and($root->can('delete', MeetingDocument::factory()->create()))->toBeTrue();
    });
});
