<?php

use App\Enums\Catalog;
use App\Filament\Resources\CatalogItems\Pages\ManageCatalogItems;
use App\Filament\Resources\CounterpartyTypes\Pages\CreateCounterpartyType;
use App\Filament\Resources\CounterpartyTypes\Pages\EditCounterpartyType;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Models\CatalogItem;
use App\Models\CounterpartyType;
use App\Models\ServiceRequest;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Spatie\Permission\Models\Permission;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Livewire\livewire;

beforeEach(fn () => seedConfiguration());

describe('acceso', function () {
    it('solo quien tiene root entra a roles y catálogos', function (string $role, int $status) {
        actingAs(userWithRole($role));

        get('/roles')->assertStatus($status);
        get('/catalog-items')->assertStatus($status);
    })->with([
        'Root' => ['Root', 200],
        'soporte' => ['soporte_administrativo', 403],
        'Admin' => ['Admin', 403],
    ]);

    it('los tipos de contraparte los gestiona quien tiene su permiso', function () {
        actingAs(userWithRole('soporte_administrativo'))->get('/counterparty-types')->assertForbidden();
        actingAs(userWithRole('Root'))->get('/counterparty-types')->assertOk();
    });
});

describe('roles y permisos', function () {
    it('cambiar los permisos de un rol se aplica de inmediato', function () {
        $operator = userWithRole('Operador');
        $role = role('Operador');
        expect($operator->can('viewHistory', ServiceRequest::class))->toBeFalse();

        actingAs(userWithRole('Root'));
        $permissionIds = $role->permissions()->pluck('id')->push(
            Permission::findByName('service.history')->id
        )->all();

        livewire(EditRole::class, ['record' => $role->getKey()])
            ->fillForm(['permissions' => $permissionIds])
            ->call('save')
            ->assertHasNoFormErrors();

        expect(User::find($operator->id)?->can('viewHistory', ServiceRequest::class))->toBeTrue();
    });

    it('un rol con usuarios no se puede borrar', function () {
        userWithRole('Standard');
        actingAs(userWithRole('Root'));

        livewire(EditRole::class, ['record' => role('Standard')->getKey()])
            ->assertActionHidden('delete');
    });
});

describe('tipos de contraparte', function () {
    it('el editor de documentos sale de los catálogos y guarda la configuración', function () {
        CatalogItem::create(['catalog' => Catalog::DocumentKinds, 'value' => 'sarlaft_form_file', 'label' => 'Formulario SARLAFT', 'sort_order' => 99]);
        actingAs(userWithRole('Root'));

        livewire(CreateCounterpartyType::class)
            ->fillForm([
                'label' => 'Franquiciado',
                'name' => 'Franquiciado',
                'document_config.Natural.sarlaft_form_file' => 'required',
                'document_config.Juridica.rut_file' => 'optional',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $config = CounterpartyType::where('name', 'Franquiciado')->sole()->document_config;

        expect($config['Natural']['sarlaft_form_file'])->toBe('required')
            ->and($config['Juridica']['rut_file'])->toBe('optional')
            ->and($config['Natural']['vixor_file'])->toBe('hidden');
    });

    it('la clave interna no se cambia al editar', function () {
        actingAs(userWithRole('Root'));
        $type = CounterpartyType::where('name', 'Proveedor')->sole();

        livewire(EditCounterpartyType::class, ['record' => $type->getKey()])
            ->assertFormFieldDisabled('name');
    });

    it('Root elige para qué tipos de persona se pide el representante legal', function () {
        actingAs(userWithRole('Root'));
        $type = CounterpartyType::where('name', 'Empleado')->sole();

        expect(CounterpartyType::where('name', 'Proveedor')->sole()->legal_representative_person_types)->toBe(['Juridica'])
            ->and($type->legal_representative_person_types)->toBeNull();

        livewire(EditCounterpartyType::class, ['record' => $type->getKey()])
            ->fillForm(['legal_representative_person_types' => ['Juridica', 'Natural']])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($type->refresh()->legal_representative_person_types)->toBe(['Juridica', 'Natural']);
    });
});

describe('catálogos', function () {
    it('crea un ítem, lo marca por defecto y desmarca el anterior', function () {
        actingAs(userWithRole('Root'));

        livewire(ManageCatalogItems::class)->set('activeTab', 'results')
            ->callAction(TestAction::make('create')->table(), ['value' => 'En estudio', 'label' => 'En estudio', 'is_default' => true])
            ->assertHasNoFormErrors();

        expect(CatalogItem::defaultValue(Catalog::Results))->toBe('En estudio')
            ->and(CatalogItem::query()->where('catalog', 'results')->where('is_default', true)->count())->toBe(1);
    });

    it('no deja repetir un valor en el mismo catálogo', function () {
        actingAs(userWithRole('Root'));

        livewire(ManageCatalogItems::class)->set('activeTab', 'results')
            ->callAction(TestAction::make('create')->table(), ['value' => 'Favorable', 'label' => 'Otro'])
            ->assertHasFormErrors(['value' => 'unique']);
    });

    it('el valor guardado no se edita', function () {
        actingAs(userWithRole('Root'));
        $item = CatalogItem::query()->where('catalog', 'results')->where('value', 'Favorable')->sole();

        livewire(ManageCatalogItems::class)->set('activeTab', 'results')
            ->mountAction(TestAction::make('edit')->table($item))
            ->assertFormFieldDisabled('value');
    });

    it('muestra una pestaña por catálogo, cada una con solo sus ítems y su explicación', function () {
        actingAs(userWithRole('Root'));
        $result = CatalogItem::query()->where('catalog', 'results')->where('value', 'Favorable')->sole();
        $service = CatalogItem::query()->where('catalog', 'service_types')->firstOrFail();

        livewire(ManageCatalogItems::class)
            ->assertSee(__('ui.catalogs.tabs.document_types'))
            ->assertSeeHtml('fi-vertical')
            ->set('activeTab', 'results')
            ->assertSee(__('ui.catalogs.help.results'))
            ->assertCanSeeTableRecords([$result])
            ->assertCanNotSeeTableRecords([$service]);
    });

    it('el nombre llena el código interno al crear', function () {
        actingAs(userWithRole('Root'));

        livewire(ManageCatalogItems::class)->set('activeTab', 'person_types')
            ->mountAction(TestAction::make('create')->table())
            ->fillForm(['label' => 'Patrimonio autónomo'])
            ->assertSchemaStateSet(['value' => 'Patrimonio autónomo'])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        expect(CatalogItem::query()->where('catalog', 'person_types')->where('value', 'Patrimonio autónomo')->exists())->toBeTrue();
    });
});

it('cada permiso se explica con una descripción sencilla, sin el nombre técnico', function () {
    foreach (App\Enums\Permission::cases() as $permission) {
        expect($permission->getDescription())->not->toBe("permissions.{$permission->name}");
    }

    actingAs(userWithRole('Root'));
    livewire(EditRole::class, ['record' => role('Standard')->getKey()])
        ->assertSee(App\Enums\Permission::ServiceReport->getDescription())
        ->assertDontSee('service.report');
});
