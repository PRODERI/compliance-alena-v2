<?php

use App\Enums\ServiceRequestStatus;
use App\Exports\ServiceRequestsReport;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\GenerateReports;
use App\Filament\Widgets\RequestCountsWidget;
use App\Filament\Widgets\RequestTotalsWidget;
use App\Models\ServiceRequest;
use Filament\Actions\Testing\TestAction;
use Maatwebsite\Excel\Facades\Excel;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\freezeTime;
use function Pest\Livewire\livewire;

beforeEach(fn () => seedConfiguration());

/*
 * Regresión del Excel de "Generar informes": columnas DD de v1, sin proveedor (D2) ni contabilidad (D3),
 * más el representante legal, la dirección y los miembros adicionales.
 */

const CLIENT_HEADINGS = [
    'Code', 'Fecha de solicitud', 'Empresa', 'Usuario', 'Tipo de servicio', 'Evaluado', 'Identificación', 'Contraparte',
    'Representante legal', 'Identificación del representante legal', 'Cargo', 'Dirección', 'Ciudad', 'Miembros adicionales', 'Comentario del Cliente', 'Formatos', 'Informe', 'Concepto', '¿Es PEP?',
    'Fecha de finalizado el servicio', 'Persona de contacto', 'Cargo de la persona de contacto',
    'Correo de la persona de contacto', 'Estado', 'Fecha paso a DDI', 'Motivo paso a DDI', 'Comentario del Operador', 'Observación',
];

it('el cliente recibe las 28 columnas y el operador además la de Operador', function () {
    $query = ServiceRequest::query();

    expect((new ServiceRequestsReport($query, false))->headings())->toBe(CLIENT_HEADINGS);

    $operatorHeadings = CLIENT_HEADINGS;
    array_splice($operatorHeadings, 2, 0, ['Operador']);
    expect((new ServiceRequestsReport($query, true))->headings())->toBe($operatorHeadings);
});

it('cada fila tiene los valores en el orden de los encabezados', function () {
    $operator = userWithRole('Operador');
    $request = ServiceRequest::factory()->for(userWithRole('Standard'))->status(ServiceRequestStatus::Done)->create([
        'code' => 'OSR9', 'result' => 'Favorable', 'is_pep' => true, 'counterparty' => 'Otros', 'counterparty_detail' => 'Arrendador',
        'operador_to_customer_comment' => '<p>Todo en orden</p>', 'user_operador_id' => $operator->id,
        'created_at' => '2026-11-02 15:00:00', 'date_end_service' => '2026-11-03 20:30:00',
        'address' => 'Calle 1 # 2-3', 'legal_representative_name' => 'ANA GÓMEZ', 'legal_representative_identification' => '52123456',
    ]);
    $request->members()->createMany([
        ['position' => 1, 'type_document' => 'Cedula de Ciudadania', 'identification_number' => '111', 'name' => 'LUIS PÉREZ', 'role' => 'accionista '],
        ['position' => 2, 'name' => 'MARTA DÍAZ'],
    ]);
    $request->documents()->create(['kind' => 'rut_file', 'disk' => 'local', 'path' => 'a.pdf']);
    $request->documents()->create(['kind' => 'result_document', 'disk' => 'local', 'path' => 'r.pdf']);

    $export = new ServiceRequestsReport(ServiceRequest::query(), true);
    $row = array_combine($export->headings(), $export->map($request->load(['user.company', 'operator', 'documents', 'members'])));

    expect($row)->toMatchArray([
        'Code' => 'OSR9',
        'Fecha de solicitud' => '2026-11-02 10:00:00',
        'Operador' => $operator->fullName(),
        'Contraparte' => 'Otros (Arrendador)',
        'Representante legal' => 'ANA GÓMEZ',
        'Identificación del representante legal' => '52123456',
        'Dirección' => 'Calle 1 # 2-3',
        'Miembros adicionales' => 'LUIS PÉREZ (Accionista) · Cédula de ciudadanía 111; MARTA DÍAZ',
        'Formatos' => 'RUT',
        'Concepto' => 'Favorable',
        '¿Es PEP?' => 'Sí',
        'Fecha de finalizado el servicio' => '2026-11-03 15:30:00',
        'Estado' => 'Realizado',
        'Comentario del Operador' => 'Todo en orden',
    ])->and($row['Informe'])->toContain('OSR9');
});

it('descarga el Excel con los filtros de la tabla y el alcance del usuario', function () {
    // El nombre del archivo lleva la hora con segundos: se congela para que no cambie a mitad del test.
    freezeTime();
    Excel::fake();
    $client = userWithRole('Standard');
    ServiceRequest::factory()->for($client)->create();
    ServiceRequest::factory()->for($client)->status(ServiceRequestStatus::Done)->create(['result' => 'Favorable']);
    ServiceRequest::factory()->create();

    actingAs($client);
    livewire(GenerateReports::class)
        ->assertCountTableRecords(2)
        ->filterTable('status', [ServiceRequestStatus::Done->value])
        ->assertCountTableRecords(1)
        ->callAction(TestAction::make('export')->table());

    Excel::assertDownloaded('Informe_'.now()->timezone(config('compliance.display_timezone'))->format('d-m-Y-His').'.xlsx',
        fn (ServiceRequestsReport $export) => $export->query()->count() === 1 && ! in_array('Operador', $export->headings(), true));
});

it('Generar informes exige su permiso', function () {
    actingAs(userWithRole('Empleados'))->get('/generar-informes')->assertForbidden();
    actingAs(userWithRole('Standard'))->get('/generar-informes')->assertOk();
});

it('la tarjeta de DDI separa las que están en curso del total desde el inicio', function () {
    $client = userWithRole('Standard');
    ServiceRequest::factory()->for($client)->status(ServiceRequestStatus::Intensified)->create(['intensified_at' => now()]);
    ServiceRequest::factory()->for($client)->status(ServiceRequestStatus::Done)->create(['type_service' => 'Debida Diligencia Intensificada']);
    ServiceRequest::factory()->for($client)->status(ServiceRequestStatus::Done)->create(['intensified_at' => now()->subMonth()]);
    ServiceRequest::factory()->for($client)->create();

    actingAs($client);
    livewire(RequestCountsWidget::class)->assertSee(__('ui.dashboard.current_heading'))
        ->assertSeeInOrder([__('ui.dashboard.ddi_current'), '1'])->assertDontSee(__('ui.dashboard.ddi_total'));
    livewire(RequestTotalsWidget::class)->assertSee(__('ui.dashboard.totals_heading'))
        ->assertSeeInOrder(['Total', '4', __('ui.dashboard.ddi_total'), '3']);
});

it('el escritorio muestra las solicitudes por estado de quien las puede ver', function () {
    $client = userWithRole('Standard');
    ServiceRequest::factory()->for($client)->count(2)->create();
    ServiceRequest::factory()->for($client)->status(ServiceRequestStatus::Rejected)->create();

    actingAs($client)->get('/')->assertOk();
    livewire(RequestCountsWidget::class)->assertSee('Pendientes');
    livewire(RequestTotalsWidget::class)->assertSee(__('ui.dashboard.closed_unfinished_help', ['rejected' => 1, 'cancelled' => 0]));
    livewire(Dashboard::class)->assertOk();

    actingAs(userWithRole('Empleados'));
    expect(RequestCountsWidget::canView())->toBeFalse();
});
