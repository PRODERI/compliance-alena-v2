<?php

use App\Enums\Catalog;
use App\Enums\DocumentRequirement;
use App\Models\CatalogItem;
use App\Models\Company;
use App\Services\ServiceRequests\RequestFormRules;

beforeEach(fn () => seedConfiguration());

function rules(): RequestFormRules
{
    return app(RequestFormRules::class);
}

function documentKind(string $value): CatalogItem
{
    return CatalogItem::query()->where('catalog', Catalog::DocumentKinds)->where('value', $value)->sole();
}

it('ofrece los servicios contratados por la empresa', function () {
    $company = Company::factory()->create();
    $company->services()->create(['service_type' => 'Debida Diligencia', 'price' => 100]);

    expect(array_keys(rules()->serviceTypeOptions(userWithRole('Standard', $company))))->toBe(['Debida Diligencia']);
});

it('sin servicios registrados ofrece todos los activos (como el Oficial en v1)', function () {
    expect(array_keys(rules()->serviceTypeOptions(userWithRole('Oficial de Cumplimiento'))))
        ->toBe(['Debida Diligencia', 'Debida Diligencia Intensificada']);
});

it('ofrece cada contraparte solo en sus tipos de servicio', function () {
    $user = userWithRole('Standard');

    $dd = array_keys(rules()->counterpartyOptions($user, 'Debida Diligencia'));
    $ddi = array_keys(rules()->counterpartyOptions($user, 'Debida Diligencia Intensificada'));

    expect(in_array('Cliente', $dd, true))->toBeTrue()
        ->and(in_array('Cliente DDI', $dd, true))->toBeFalse()
        ->and(in_array('Cliente DDI', $ddi, true))->toBeTrue()
        ->and(in_array('Cliente', $ddi, true))->toBeFalse();
});

it('limita las contrapartes a las asignadas al usuario', function () {
    $user = userWithRole('Standard');
    $user->counterparties()->create(['counterparty' => 'Proveedor']);

    expect(array_keys(rules()->counterpartyOptions($user, 'Debida Diligencia')))->toBe(['Proveedor']);
});

it('pide los documentos según la contraparte y el tipo de persona', function () {
    expect(rules()->documentRequirement('Proveedor', 'Natural', documentKind('rut_file'), 'Debida Diligencia'))->toBe(DocumentRequirement::Required)
        ->and(rules()->documentRequirement('Proveedor', 'Natural', documentKind('vixor_file'), 'Debida Diligencia'))->toBe(DocumentRequirement::Hidden)
        ->and(rules()->documentRequirement(null, 'Natural', documentKind('rut_file'), 'Debida Diligencia'))->toBe(DocumentRequirement::Hidden);
});

it('Vixor aparece opcional para todas las contrapartes solo en DDI (regla configurable)', function () {
    expect(rules()->documentRequirement('Proveedor', 'Natural', documentKind('vixor_file'), 'Debida Diligencia Intensificada'))
        ->toBe(DocumentRequirement::Optional);

    documentKind('vixor_file')->update(['settings' => ['service_types' => ['Debida Diligencia Intensificada'], 'requirement' => 'required']]);

    expect(rules()->documentRequirement('Proveedor', 'Natural', documentKind('vixor_file'), 'Debida Diligencia Intensificada'))
        ->toBe(DocumentRequirement::Required);
});

it('la contraparte Otros pide una descripción', function () {
    expect(rules()->counterpartyRequiresDetail('Otros'))->toBeTrue()
        ->and(rules()->counterpartyRequiresDetail('Proveedor'))->toBeFalse();
});
