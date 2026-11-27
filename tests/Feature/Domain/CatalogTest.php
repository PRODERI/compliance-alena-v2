<?php

use App\Enums\Catalog;
use App\Models\CatalogItem;
use Database\Seeders\CatalogSeeder;

use function Pest\Laravel\seed;

beforeEach(fn () => seed(CatalogSeeder::class));

/*
 * Los valores iniciales son los strings guardados en la base de producción de v1 (inventario P1).
 * El ETL los lee tal cual: cambiar un valor exige migrar los datos; la etiqueta sí se puede cambiar libremente.
 */
it('siembra los valores de producción', function (Catalog $catalog, array $values) {
    expect(CatalogItem::values($catalog))->toBe($values);
})->with([
    'tipos de servicio' => [Catalog::ServiceTypes, ['Debida Diligencia', 'Debida Diligencia Intensificada']],
    'resultados' => [Catalog::Results, ['Favorable', 'Desfavorable', 'Sin Definir', 'Favorable con observación', 'Para revisión']],
    'tipos de persona' => [Catalog::PersonTypes, ['Natural', 'Juridica']],
    'tipos de documento' => [Catalog::DocumentTypes, ['Cedula de Ciudadania', 'NIT', 'NIT Extranjero', 'Permiso de Permanencia', 'Personas expuestas políticamente']],
    'identificación de empresa' => [Catalog::CompanyIdentificationTypes, ['cc', 'ce', 'nit', 'pp', 'pep', 'ppt']],
    'documentos del cliente' => [Catalog::DocumentKinds, [
        'identification_document_file', 'rut_file', 'chamber_commerce_file', 'financial_state_file', 'bank_certification_file',
        'commercial_references_file', 'shareholding_composition_file', 'statement_income_file', 'knowledge_format_file',
        'credit_application_file', 'payment_slip_file', 'vixor_file', 'other_file',
    ]],
    'roles de miembros' => [Catalog::MemberRoles, ['representante legal ', 'accionista ', 'junta directiva', 'maximo organo', 'apoderado', 'revisor fiscal principal', 'revisor fiscal suplente']],
    'modalidades' => [Catalog::MeetingModalities, ['virtual', 'presencial']],
    'tipos de asistente' => [Catalog::MeetingAssistantTypes, ['Organizador', 'Participante']],
]);

it('cada catálogo del enum tiene ítems sembrados', function () {
    foreach (Catalog::cases() as $catalog) {
        expect(CatalogItem::values($catalog))->not->toBeEmpty();
    }
});

it('las reglas de v1 quedan en la configuración del catálogo', function () {
    $cedula = CatalogItem::item(Catalog::DocumentTypes, 'Cedula de Ciudadania');
    $nit = CatalogItem::item(Catalog::DocumentTypes, 'NIT');

    expect($cedula?->setting('min_length'))->toBe(5)
        ->and($cedula?->setting('max_length'))->toBe(12)
        ->and($nit?->setting('min_length'))->toBe(9)
        ->and(CatalogItem::item(Catalog::DocumentTypes, 'NIT Extranjero')?->setting('allowed_for_members'))->toBeFalse()
        ->and(CatalogItem::defaultValue(Catalog::Results))->toBe('Sin Definir')
        ->and(CatalogItem::item(Catalog::ServiceTypes, 'Debida Diligencia Intensificada')?->setting('enhanced'))->toBeTrue();
});

it('los cambios desde la aplicación se ven de inmediato y el seeder no los pisa', function () {
    CatalogItem::options(Catalog::Results);

    CatalogItem::query()->where('catalog', 'results')->where('value', 'Favorable')->firstOrFail()
        ->update(['label' => 'Aprobado', 'color' => 'primary']);
    CatalogItem::create(['catalog' => Catalog::Results, 'value' => 'En estudio', 'label' => 'En estudio', 'sort_order' => 99]);
    CatalogItem::query()->where('catalog', 'results')->where('value', 'Para revisión')->firstOrFail()->update(['is_active' => false]);

    seed(CatalogSeeder::class);

    expect(CatalogItem::labelFor(Catalog::Results, 'Favorable'))->toBe('Aprobado')
        ->and(CatalogItem::colorFor(Catalog::Results, 'Favorable'))->toBe('primary')
        ->and(CatalogItem::values(Catalog::Results))->toContain('En estudio')
        ->and(CatalogItem::values(Catalog::Results))->not->toContain('Para revisión');
});

it('funciona con la caché en base de datos, como en producción', function () {
    config(['cache.default' => 'database']);

    CatalogItem::options(Catalog::Results);

    expect(CatalogItem::labelFor(Catalog::Results, 'Favorable'))->toBe('Favorable')
        ->and(CatalogItem::item(Catalog::DocumentTypes, 'NIT')?->setting('min_length'))->toBe(9);
});

it('un valor que ya no está en el catálogo se muestra tal cual', function () {
    expect(CatalogItem::labelFor(Catalog::Results, 'Valor histórico'))->toBe('Valor histórico')
        ->and(CatalogItem::colorFor(Catalog::Results, 'Valor histórico'))->toBe('gray');
});
