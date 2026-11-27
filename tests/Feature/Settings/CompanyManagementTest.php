<?php

use App\Filament\Resources\Companies\Pages\CreateCompany;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Models\CatalogItem;
use App\Models\Company;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

beforeEach(fn () => seedConfiguration());

it('el Oficial ve solo sus clientes asignados, sin editarlos', function () {
    $officer = userWithRole('Oficial de Cumplimiento');
    $assigned = Company::factory()->create();
    $other = Company::factory()->create();
    $officer->assignedCompanies()->attach($assigned);

    actingAs($officer);
    livewire(ListCompanies::class)
        ->assertCanSeeTableRecords([$assigned])
        ->assertCanNotSeeTableRecords([$other]);

    livewire(ViewCompany::class, ['record' => $assigned->getKey()])->assertOk();
    actingAs($officer)->get("/companies/{$other->getKey()}")->assertNotFound();
    actingAs($officer)->get("/companies/{$assigned->getKey()}/edit")->assertForbidden();
});

it('la empresa propia no aparece en la lista de clientes', function () {
    $support = userWithRole('soporte_administrativo');
    $internal = Company::factory()->create(['is_internal' => true]);
    $client = Company::factory()->create();

    actingAs($support);
    livewire(ListCompanies::class)
        ->assertCanSeeTableRecords([$client])
        ->assertCanNotSeeTableRecords([$internal]);
});

it('crea un cliente con sus servicios contratados del catálogo', function () {
    actingAs(userWithRole('soporte_administrativo'));

    livewire(CreateCompany::class)
        ->fillForm([
            'identification_type' => 'nit',
            'nit' => '900123456',
            'name' => 'Comercial Ñandú',
            'services' => [
                ['service_type' => 'Debida Diligencia', 'price' => 120000],
                ['service_type' => 'Debida Diligencia Intensificada', 'price' => 250000],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $company = Company::where('nit', '900123456')->sole();

    expect($company->name)->toBe('COMERCIAL ÑANDÚ')
        ->and($company->services()->pluck('price', 'service_type')->map(fn ($p) => (float) $p)->all())
        ->toBe(['Debida Diligencia' => 120000.0, 'Debida Diligencia Intensificada' => 250000.0]);
});

it('no deja repetir un tipo de servicio', function () {
    actingAs(userWithRole('soporte_administrativo'));

    livewire(CreateCompany::class)
        ->fillForm([
            'identification_type' => 'nit', 'nit' => '1', 'name' => 'X',
            'services' => [['service_type' => 'Debida Diligencia'], ['service_type' => 'Debida Diligencia']],
        ])
        ->call('create')
        ->assertHasFormErrors();
});

it('ofrece solo los tipos de servicio activos del catálogo', function () {
    CatalogItem::query()->where('catalog', 'service_types')->where('value', 'Debida Diligencia Intensificada')->firstOrFail()->update(['is_active' => false]);
    $company = Company::factory()->create();
    actingAs(userWithRole('soporte_administrativo'));

    livewire(EditCompany::class, ['record' => $company->getKey()])
        ->fillForm(['services' => [['service_type' => 'Debida Diligencia Intensificada']]])
        ->call('save')
        ->assertHasFormErrors();
});
