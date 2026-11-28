<?php

use App\Legacy\LegacyImporter;
use App\Legacy\LegacyVerifier;
use App\Legacy\Report;
use App\Models\Company;
use App\Models\CounterpartyType;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\ServiceRequests\LegacyShape;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\LegacyFixture;

beforeEach(function () {
    seedConfiguration();
    LegacyFixture::create();
});

function import(): Report
{
    return app(LegacyImporter::class)->run();
}

it('importa empresas con sus servicios contratados y marca la propia', function () {
    import();

    expect(Company::find('c-cliente')?->services()->pluck('price', 'service_type')->map(fn ($p) => (float) $p)->all())
        ->toBe(['Debida Diligencia' => 120000.0, 'Debida Diligencia Intensificada' => 250000.0])
        ->and(Company::find('c-proderi')?->is_internal)->toBeTrue()
        ->and(Company::find('c-cliente')?->is_internal)->toBeFalse();
});

it('conserva la contraseña y asigna los roles por nombre', function () {
    import();

    $operator = User::find('u-operador');

    expect($operator?->hasRole('Operador'))->toBeTrue()
        ->and(DB::table('users')->where('id', 'u-operador')->value('password'))->toStartWith('$2y$12$hashdeprueba')
        ->and($operator?->profile?->signature_path)->toBe('signatures/f.png')
        ->and($operator?->assignedCompanies()->pluck('companies.id')->all())->toBe(['c-cliente']);
});

it('un usuario con solo roles que salen queda inactivo y sin rol, y se reporta', function () {
    $report = import();

    $accountant = User::find('u-contador');

    expect($accountant?->is_active)->toBeFalse()
        ->and($accountant?->roles)->toHaveCount(0)
        ->and(implode(' ', $report->warnings['roles']))->toContain('u-contador');
});

it('ignora y reporta las asignaciones de rol huérfanas', function () {
    $report = import();

    expect($report->stages['roles']['skipped'])->toBe(1)
        ->and(implode(' ', $report->warnings['roles']))->toContain('u-cliente-borrado');
});

it('trae el catálogo de contrapartes de producción sin perder la configuración de v2', function () {
    import();

    $provider = CounterpartyType::where('name', 'Proveedor')->sole();
    $clientDdi = CounterpartyType::where('name', 'Cliente DDI')->sole();

    expect($provider->label)->toBe('Proveedor (v1)')
        ->and($provider->document_config)->toBe(['Natural' => ['rut_file' => 'required']])
        ->and($clientDdi->service_types)->toBe(['Debida Diligencia Intensificada']);
});

it('normaliza las contrapartes y los valores vacíos', function () {
    import();

    $first = ServiceRequest::findOrFail('sr-1');
    $second = ServiceRequest::findOrFail('sr-2');
    $third = ServiceRequest::findOrFail('sr-3');

    expect([$first->counterparty, $first->is_pep])->toBe(['Cliente DDI', true])
        ->and([$second->counterparty, $second->counterparty_detail, $second->person_type, $second->is_pep])->toBe(['Otros', 'Arrendador del local', null, null])
        ->and([$third->counterparty, $third->user_operador_id])->toBe(['Asesor Externo', null])
        ->and(DB::table('user_counterparties')->value('counterparty'))->toBe('Cliente DDI');
});

it('pasa a UTC la fecha de cierre, que v1 guardaba en hora de Colombia', function () {
    import();

    // created_at es TIMESTAMP (ya en UTC) y queda igual; date_end_service es DATETIME local: 10:00 en Bogotá = 15:00 UTC.
    $request = DB::table('service_requests')->where('id', 'sr-1')->first();

    expect($request->date_end_service)->toBe('2026-05-03 15:00:00')
        ->and($request->created_at)->toBe('2026-05-01 14:00:00');
});

it('normaliza todas las formas de formats, informes y miembros', function () {
    import();

    $documents = fn (string $id) => DB::table('service_request_documents')->where('service_request_id', $id)->orderBy('id')
        ->get(['kind', 'position', 'source_key', 'source_shape', 'path'])->map(fn ($d) => (array) $d)->all();

    expect($documents('sr-1'))->toBe([
        ['kind' => 'rut_file', 'position' => 0, 'source_key' => 'a1b2', 'source_shape' => 'object', 'path' => 'CONSULTORES/C/rut.pdf'],
        ['kind' => 'rut_file', 'position' => 1, 'source_key' => 'c3d4', 'source_shape' => 'object', 'path' => 'CONSULTORES/C/rut-2.pdf'],
        ['kind' => 'other_file', 'position' => 0, 'source_key' => null, 'source_shape' => 'string', 'path' => 'CONSULTORES/C/otro.pdf'],
        ['kind' => 'ddi_additional_files', 'position' => 0, 'source_key' => null, 'source_shape' => 'list', 'path' => 'CONSULTORES/C/ddi-1.pdf'],
        ['kind' => 'ddi_additional_files', 'position' => 1, 'source_key' => null, 'source_shape' => 'list', 'path' => 'CONSULTORES/C/ddi-2.pdf'],
        ['kind' => 'result_document', 'position' => 0, 'source_key' => null, 'source_shape' => 'list', 'path' => 'CONSULTORES/C/informe-1.pdf'],
        ['kind' => 'result_document', 'position' => 1, 'source_key' => null, 'source_shape' => 'list', 'path' => 'CONSULTORES/C/informe-2.pdf'],
    ])
        ->and($documents('sr-2'))->toBe([['kind' => 'result_document', 'position' => 0, 'source_key' => null, 'source_shape' => 'string', 'path' => 'CONSULTORES/C/informe.pdf']])
        ->and(array_column($documents('sr-3'), 'kind'))->toBe(['custom_concept_document'])
        ->and(DB::table('service_request_members')->count())->toBe(1);
});

it('reconstruye los JSON con la misma forma de v1', function () {
    import();
    $shape = app(LegacyShape::class);
    $request = ServiceRequest::with(['documents', 'members'])->findOrFail('sr-1');

    expect($shape->formats($request))->toBe([
        'rut_file' => ['a1b2' => 'CONSULTORES/C/rut.pdf', 'c3d4' => 'CONSULTORES/C/rut-2.pdf'],
        'other_file' => 'CONSULTORES/C/otro.pdf',
        'ddi_additional_files' => ['CONSULTORES/C/ddi-1.pdf', 'CONSULTORES/C/ddi-2.pdf'],
    ])
        ->and(json_decode((string) $shape->resultDocument($request), true))->toBe(['CONSULTORES/C/informe-1.pdf', 'CONSULTORES/C/informe-2.pdf'])
        ->and($shape->members($request))->toBe(['m-1' => ['type_document' => 'NIT', 'identification_number' => '1', 'name' => 'SOCIO', 'role' => 'accionista ']])
        ->and($shape->resultDocument(ServiceRequest::with('documents')->findOrFail('sr-2')))->toBe('CONSULTORES/C/informe.pdf');
});

it('importa actas, firmas, evidencias, lecturas e historial', function () {
    import();

    $meeting = (array) DB::table('meeting_documents')->find(7);

    expect([$meeting['code'], (int) $meeting['signature_status'], $meeting['modality']])->toBe(['ACTA-7', 2, null])
        ->and((int) DB::table('meeting_signatures')->where('id', 11)->value('approved'))->toBe(0)
        ->and(DB::table('meeting_evidences')->count())->toBe(1)
        ->and(DB::table('document_reads')->count())->toBe(1);

    $activity = Activity::query()->findOrFail(40);
    expect($activity->subject_type)->toBe(Company::class)
        ->and($activity->attribute_changes?->toArray())->toBe(['attributes' => ['name' => 'CLIENTE UNO'], 'old' => ['name' => 'CLIENTE 1']])
        ->and($activity->getProperty('ip'))->toBe('10.0.0.2');
});

it('importa soporte conservando IDs y emparejando las categorías por nombre', function () {
    config(['legacy.support_attachments_disk' => 's3']);
    import();

    $other = DB::table('support_categories')->where('name', 'Otro')->sole();
    $ticket = DB::table('support_tickets')->where('id', 30);

    expect(DB::table('support_categories')->where('name', 'Otro')->count())->toBe(1)
        ->and((int) $other->first_response_hours)->toBe(6)
        ->and((int) (clone $ticket)->value('category_id'))->toBe((int) $other->id)
        ->and((int) DB::table('support_attention_log')->where('id', 80)->value('category_id'))->toBe((int) $other->id)
        ->and(DB::table('support_categories')->where('name', 'Reportes')->value('active'))->toBeIn([0, false])
        ->and((clone $ticket)->value('status'))->toBe('resolved')
        ->and(DB::table('support_ticket_messages')->where('ticket_id', 30)->count())->toBe(1)
        ->and(DB::table('support_ticket_attachments')->where('id', 60)->value('disk'))->toBe('s3')
        ->and(DB::table('support_ticket_events')->where('ticket_id', 30)->count())->toBe(1)
        ->and(DB::table('support_settings')->where('key', 'reopen_window_days')->value('value'))->toBe('5')
        ->and(DB::table('support_canned_responses')->count())->toBe(1);
});

it('es idempotente y la verificación cuadra', function () {
    import();
    import();

    expect(DB::table('service_request_documents')->count())->toBe(9)
        ->and(DB::table('company_services')->count())->toBe(2)
        ->and(DB::table('model_has_roles')->count())->toBe(3);

    $failed = array_filter(app(LegacyVerifier::class)->run(), fn (array $check) => ! $check['ok']);
    expect($failed)->toBe([]);
});

it('la verificación detecta lo que no cuadra', function () {
    import();
    DB::table('service_request_documents')->where('kind', 'rut_file')->delete();

    expect(Artisan::call('legacy:verify'))->toBe(1);
});

it('el ensayo no guarda nada', function () {
    expect(Artisan::call('legacy:import', ['--dry-run' => true]))->toBe(0)
        ->and(DB::table('service_requests')->count())->toBe(0)
        ->and(DB::table('companies')->count())->toBe(0);
});

it('rechaza etapas desconocidas', function () {
    expect(Artisan::call('legacy:import', ['--only' => ['tickets']]))->toBe(1);
});
