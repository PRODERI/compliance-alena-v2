<?php

use App\Actions\Users\SaveUser;
use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Filament\Resources\Companies\RelationManagers\UsersRelationManager;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Mail\Users\Welcome;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Livewire\livewire;

beforeEach(function () {
    seedConfiguration();
    Mail::fake();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function userData(Role $role, array $overrides = []): array
{
    return [
        'name' => 'maría josé',
        'lastname' => 'peña',
        'email' => 'nuevo@example.test',
        'role_id' => $role->id,
        'is_active' => true,
        'profile' => ['department' => 'compras', 'workstation' => 'analista', 'mobile' => '3001234567'],
        ...$overrides,
    ];
}

describe('listado', function () {
    it('Root ve solo al equipo interno: los usuarios de cada cliente están en Clientes', function () {
        $root = userWithRole('Root');
        $staff = User::factory()->for(Company::factory()->create(['is_internal' => true]))->create();
        $client = User::factory()->for(Company::factory()->create(['is_internal' => false]))->create();

        actingAs($root);
        livewire(ListUsers::class)
            ->assertCanSeeTableRecords([$staff])
            ->assertCanNotSeeTableRecords([$client])
            ->assertSee(__('ui.pages.users_staff'));

        // Desde Clientes → Ver usuarios se sigue editando al usuario del cliente.
        actingAs($root)->get(UserResource::getUrl('edit', ['record' => $client]))->assertOk();
    });

    it('el Admin de un cliente solo ve los usuarios de su empresa', function () {
        $admin = userWithRole('Admin');
        $colleague = User::factory()->for($admin->company)->create();
        $stranger = User::factory()->create();

        actingAs($admin);
        livewire(ListUsers::class)
            ->assertCanSeeTableRecords([$colleague])
            ->assertCanNotSeeTableRecords([$stranger]);
    });

    it('el equipo interno que solo gestiona clientes no ve sus usuarios en Usuarios: los gestiona desde Clientes', function (string $role) {
        $internal = Company::factory()->create(['is_internal' => true]);
        $actor = userWithRole($role, $internal);
        $staff = User::factory()->for($internal)->create();
        $client = User::factory()->for(Company::factory()->create(['is_internal' => false]))->create();

        actingAs($actor);
        livewire(ListUsers::class)
            ->assertCanNotSeeTableRecords([$client])
            ->assertSee(__('ui.pages.users_staff'));

        expect(UserResource::shouldRegisterNavigation())->toBeFalse()
            ->and($actor->can('update', $staff))->toBeFalse();
    })->with(['soporte_administrativo', 'Oficial de Cumplimiento']);

    it('un usuario Standard no entra a Usuarios', function () {
        actingAs(userWithRole('Standard'))->get('/users')->assertForbidden();
    });
});

describe('crear', function () {
    it('crea el usuario con perfil, rol y contrapartes y envía el enlace para crear la contraseña', function () {
        $admin = userWithRole('Admin');
        actingAs($admin);

        livewire(CreateUser::class)
            ->fillForm(userData(role('Standard'), ['counterparties' => ['Proveedor', 'Cliente']]))
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'nuevo@example.test')->sole();

        expect($user->name)->toBe('MARÍA JOSÉ')
            ->and($user->lastname)->toBe('PEÑA')
            ->and($user->company_id)->toBe($admin->company_id)
            ->and($user->hasRole('Standard'))->toBeTrue()
            ->and($user->profile?->workstation)->toBe('ANALISTA')
            ->and($user->counterparties()->pluck('counterparty')->sort()->values()->all())->toBe(['Cliente', 'Proveedor']);

        Mail::assertQueued(Welcome::class, function (Welcome $mail) use ($user) {
            $html = $mail->render();

            return $mail->hasTo($user->email)
                && str_contains($html, 'password-reset')
                && ! str_contains(strtolower($html), 'contraseña:');
        });
    });

    it('el Admin solo ofrece roles de cliente y no puede asignar otros', function () {
        $admin = userWithRole('Admin');

        expect($admin->assignableRoles()->pluck('name')->sort()->values()->all())->toBe(['Admin', 'Standard']);

        expect(fn () => app(SaveUser::class)->handle($admin, userData(role('Root'))))
            ->toThrow(AuthorizationException::class);
    });

    it('quien tiene root.user.* asigna cualquier rol menos los que tienen root', function () {
        $role = Role::create(['name' => 'Gestor de usuarios', 'guard_name' => 'web']);
        $role->givePermissionTo('root.user.index', 'root.user.create', 'root.user.edit');
        $manager = User::factory()->create();
        $manager->assignRole($role);

        $names = $manager->assignableRoles()->pluck('name')->all();

        expect($names)->toContain('Operador', 'Admin');
        expect($names)->not->toContain('Root');
    });

    it('el Oficial crea usuarios solo en sus empresas asignadas', function () {
        $officer = userWithRole('Oficial de Cumplimiento');
        $assigned = Company::factory()->create();
        $other = Company::factory()->create();
        $officer->assignedCompanies()->attach($assigned);

        $user = app(SaveUser::class)->handle($officer, userData(role('Admin'), ['company_id' => $assigned->id]));
        expect($user->company_id)->toBe($assigned->id);

        expect(fn () => app(SaveUser::class)->handle($officer, userData(role('Admin'), ['email' => 'otro@example.test', 'company_id' => $other->id])))
            ->toThrow(AuthorizationException::class);
    });

    it('las empresas asignadas solo se guardan si el rol tiene ese alcance', function () {
        $root = userWithRole('Root');
        $company = Company::factory()->create();

        $internal = Company::factory()->create(['is_internal' => true]);

        $officer = app(SaveUser::class)->handle($root, userData(role('Oficial de Cumplimiento'), ['company_id' => $internal->id, 'assigned_companies' => [$company->id]]));
        $standard = app(SaveUser::class)->handle($root, userData(role('Standard'), ['email' => 's@example.test', 'company_id' => $company->id, 'assigned_companies' => [$company->id]]));

        expect($officer->assignedCompanies()->count())->toBe(1)
            ->and($standard->assignedCompanies()->count())->toBe(0);
    });

    it('valida el celular con el formato configurado', function () {
        actingAs(userWithRole('Admin'));

        livewire(CreateUser::class)
            ->fillForm(userData(role('Standard'), ['profile' => ['department' => 'a', 'workstation' => 'b', 'mobile' => '123']]))
            ->call('create')
            ->assertHasFormErrors(['profile.mobile' => 'regex']);
    });
});

describe('usuarios de cliente: su propio proceso', function () {
    it('cada empresa solo acepta sus roles: la propia, internos; un cliente, de cliente', function () {
        $root = userWithRole('Root', Company::factory()->create(['is_internal' => true]));
        $client = Company::factory()->create(['is_internal' => false]);

        expect($root->assignableRolesFor($client)->pluck('name')->sort()->values()->all())->toBe(['Admin', 'Standard'])
            ->and($root->assignableRolesFor($root->company)->pluck('name')->all())->not->toContain('Admin', 'Standard');

        expect(fn () => app(SaveUser::class)->handle($root, userData(role('Operador'), ['company_id' => $client->id])))
            ->toThrow(ValidationException::class);
    });

    it('en Usuarios el equipo interno solo crea usuarios de la empresa propia', function () {
        $internal = Company::factory()->create(['is_internal' => true]);
        $client = Company::factory()->create(['is_internal' => false]);
        actingAs(userWithRole('Root', $internal));

        $options = UserResource::companyOptions();

        expect(array_key_exists($internal->id, $options))->toBeTrue()
            ->and(array_key_exists($client->id, $options))->toBeFalse();
    });

    it('desde Ver usuarios del cliente se crea y se edita ahí mismo, con la empresa fija y solo roles de cliente', function () {
        $client = Company::factory()->create(['is_internal' => false]);
        actingAs(userWithRole('Root', Company::factory()->create(['is_internal' => true])));

        livewire(UsersRelationManager::class, ['ownerRecord' => $client, 'pageClass' => ViewCompany::class])
            ->mountAction(TestAction::make('create')->table())
            ->assertFormFieldDoesNotExist('company_id')
            ->assertFormFieldExists('role_id', fn (Select $field) => array_values($field->getOptions()) === [role('Admin')->displayName(), role('Standard')->displayName()])
            ->fillForm(userData(role('Standard'), ['counterparties' => ['Proveedor']]))
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $user = User::where('email', 'nuevo@example.test')->sole();
        expect($user->company_id)->toBe($client->id)->and($user->hasRole('Standard'))->toBeTrue();

        livewire(UsersRelationManager::class, ['ownerRecord' => $client, 'pageClass' => ViewCompany::class])
            ->callAction(TestAction::make('edit')->table($user), ['role_id' => role('Admin')->id])
            ->assertHasNoFormErrors();

        expect($user->fresh()?->hasRole('Admin'))->toBeTrue();
    });
});

describe('editar y desactivar', function () {
    it('edita el rol y quita las contrapartes si el nuevo rol no crea solicitudes', function () {
        $root = userWithRole('Root', Company::factory()->create(['is_internal' => true]));
        $user = app(SaveUser::class)->handle($root, userData(role('Oficial de Cumplimiento'), ['company_id' => $root->company_id, 'counterparties' => ['Proveedor']]));

        actingAs($root);
        livewire(EditUser::class, ['record' => $user->getKey()])
            ->assertSchemaStateSet(['role_id' => role('Oficial de Cumplimiento')->id, 'counterparties' => ['Proveedor']])
            ->fillForm(['role_id' => role('Empleados')->id])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($user->fresh()?->hasRole('Empleados'))->toBeTrue()
            ->and($user->counterparties()->count())->toBe(0);
        Mail::assertQueuedCount(1);
    });

    it('desactiva un usuario pero no a sí mismo', function () {
        $admin = userWithRole('Admin');
        $colleague = User::factory()->for($admin->company)->create();

        actingAs($admin);
        livewire(ListUsers::class)
            ->assertActionHidden(TestAction::make('toggleActive')->table($admin))
            ->callAction(TestAction::make('toggleActive')->table($colleague));

        expect($colleague->fresh()?->is_active)->toBeFalse();
    });

    it('un usuario desactivado no entra al panel', function () {
        $user = userWithRole('Standard');
        $user->update(['is_active' => false]);

        actingAs($user);
        get('/')->assertForbidden();
    });
});
