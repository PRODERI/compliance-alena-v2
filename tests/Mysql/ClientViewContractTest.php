<?php

use App\Enums\ServiceRequestStatus;
use App\Models\ClientDataView;
use App\Models\Company;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestDocument;
use App\Models\ServiceRequestMember;
use App\Models\User;
use App\Services\ClientViews\ClientViewQuery;
use App\Services\ClientViews\ClientViewSync;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/*
 * Contrato de las vistas por cliente (D10, P12). Corre solo en MySQL: en CI con el servicio mysql y
 * `pest --testsuite=Mysql`; en local con DB_CONNECTION=mysql y una base terminada en _test.
 */
function withoutMysql(): bool
{
    return DB::getDriverName() !== 'mysql';
}

const WITHOUT_MYSQL = 'Las vistas por cliente solo existen en MySQL.';

afterEach(function () {
    if (DB::getDriverName() === 'mysql') {
        foreach (ClientDataView::query()->pluck('view_name') as $name) {
            app(ClientViewSync::class)->drop($name);
        }
    }
});

/** @return array{view: ClientDataView, user: User} */
function clientView(): array
{
    $company = Company::factory()->create();
    $view = ClientDataView::factory()->create(['view_name' => 'view_service_prueba', 'company_id' => $company->id]);

    return ['view' => $view, 'user' => User::factory()->for($company)->create()];
}

/** @return list<array{name: string, type: string, column_type: string}> */
function viewColumns(string $view): array
{
    return array_map(fn ($c) => ['name' => (string) $c->name, 'type' => (string) $c->type, 'column_type' => (string) $c->column_type], DB::select(
        'SELECT column_name AS name, data_type AS type, column_type AS column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ordinal_position',
        [$view],
    ));
}

function typeFamily(string $type): string
{
    return match (true) {
        $type === 'json' => 'json',
        in_array($type, ['datetime', 'timestamp'], true) => 'datetime',
        default => 'string',
    };
}

it('tiene las mismas 45 columnas que en producción, en el mismo orden y con tipos compatibles', function () {
    ['view' => $view] = clientView();
    app(ClientViewSync::class)->sync();

    /** @var array{columns: list<array{name: string, family: string}>} $contract */
    $contract = json_decode((string) file_get_contents(base_path('tests/Fixtures/client_view_contract.json')), true, flags: JSON_THROW_ON_ERROR);
    $columns = viewColumns($view->view_name);

    expect(array_column($columns, 'name'))->toBe(array_column($contract['columns'], 'name'))
        ->and(ClientViewQuery::COLUMNS)->toBe(array_column($contract['columns'], 'name'))
        ->and(array_map(fn (array $c) => typeFamily($c['type']), $columns))->toBe(array_column($contract['columns'], 'family'))
        ->and(array_filter($columns, fn (array $c) => $c['column_type'] === 'char(0)'))->toBe([]);
})->skip(fn () => withoutMysql(), WITHOUT_MYSQL);

it('reconstruye los JSON y las columnas de v1 con la forma original', function () {
    ['view' => $view, 'user' => $user] = clientView();
    config(['client_views.billing_status_since' => '2026-04-29 00:00:00', 'client_views.legacy_blank_until' => '2026-04-25 00:00:00']);

    $done = ServiceRequest::factory()->for($user)->status(ServiceRequestStatus::Done)
        ->create(['result' => 'Favorable', 'is_pep' => true, 'date_end_service' => '2026-05-02 10:00:00', 'created_at' => '2026-05-01 09:00:00']);
    $document = fn (array $values) => ServiceRequestDocument::query()->create(['service_request_id' => $done->id, 'disk' => 's3', ...$values]);
    $document(['kind' => 'rut_file', 'source_shape' => 'object', 'source_key' => 'b2', 'position' => 1, 'path' => 'C/rut-2.pdf']);
    $document(['kind' => 'rut_file', 'source_shape' => 'object', 'source_key' => 'a1', 'position' => 0, 'path' => 'C/rut.pdf']);
    $document(['kind' => 'other_file', 'source_shape' => 'string', 'position' => 0, 'path' => 'C/otro.pdf']);
    $document(['kind' => 'ddi_additional_files', 'source_shape' => 'list', 'position' => 1, 'path' => 'C/ddi-2.pdf']);
    $document(['kind' => 'ddi_additional_files', 'source_shape' => 'list', 'position' => 0, 'path' => 'C/ddi-1.pdf']);
    $document(['kind' => 'result_document', 'source_shape' => 'list', 'position' => 1, 'path' => 'C/informe-2.pdf']);
    $document(['kind' => 'result_document', 'source_shape' => 'list', 'position' => 0, 'path' => 'C/informe-1.pdf']);
    $document(['kind' => 'concept_document', 'source_shape' => 'string', 'position' => 0, 'path' => 'C/concepto.pdf']);
    ServiceRequestMember::query()->create(['service_request_id' => $done->id, 'repeater_key' => 'm-1', 'position' => 0,
        'type_document' => 'NIT', 'identification_number' => '1', 'name' => 'SOCIO', 'role' => 'accionista']);

    $old = ServiceRequest::factory()->for($user)->create(['created_at' => '2026-01-10 09:00:00', 'is_pep' => false]);
    $other = ServiceRequest::factory()->create();
    $deleted = ServiceRequest::factory()->for($user)->create();
    $deleted->delete();

    app(ClientViewSync::class)->sync();
    $rows = collect(DB::table($view->view_name)->get())->keyBy('id');

    $new = $rows[$done->id];
    $legacy = $rows[$old->id];

    expect($rows->keys()->sort()->values()->all())->toBe(collect([$done->id, $old->id])->sort()->values()->all())
        ->and($rows->has($other->id))->toBeFalse()
        ->and($rows->has($deleted->id))->toBeFalse()
        ->and(json_decode($new->formats, true))->toEqual([
            'other_file' => 'C/otro.pdf',
            'rut_file' => ['a1' => 'C/rut.pdf', 'b2' => 'C/rut-2.pdf'],
            'ddi_additional_files' => ['C/ddi-1.pdf', 'C/ddi-2.pdf'],
        ])
        ->and($new->result_document)->toBe('["C/informe-1.pdf","C/informe-2.pdf"]')
        ->and($new->concept_document)->toBe('C/concepto.pdf')
        ->and(json_decode($new->members, true))->toEqual(['m-1' => ['name' => 'SOCIO', 'role' => 'accionista', 'type_document' => 'NIT', 'identification_number' => '1']])
        ->and($new->is_pep)->toBe('Sí')
        ->and($new->status_accounting)->toBe('Por facturar')
        ->and($new->num_fact)->toBeNull()
        ->and($new->status_payment_supplier)->toBe('')
        ->and($new->provider_visit_id)->toBeNull()
        ->and($legacy->formats)->toBe('{}')
        ->and($legacy->members)->toBe('{}')
        ->and($legacy->is_pep)->toBe('No')
        ->and($legacy->num_fact)->toBe('')
        ->and($legacy->supplier_comment)->toBe('')
        ->and($legacy->concept_document)->toBe('')
        ->and($legacy->status_accounting)->toBe('')
        ->and($legacy->result_document)->toBeNull();
})->skip(fn () => withoutMysql(), WITHOUT_MYSQL);

it('una vista inactiva se quita de la base y el comando la recrea al activarla', function () {
    ['view' => $view] = clientView();

    Artisan::call('client-views:sync');
    expect(viewColumns($view->view_name))->toHaveCount(45);

    $view->update(['is_active' => false]);
    Artisan::call('client-views:sync');
    expect(viewColumns($view->view_name))->toBe([]);
})->skip(fn () => withoutMysql(), WITHOUT_MYSQL);
