<?php

use App\Actions\ServiceRequests\SaveInternalNotes;
use App\Enums\ServiceRequestStatus;
use App\Filament\Resources\Operation\FinishedRequests\Pages\ListFinishedRequests;
use App\Filament\Resources\Operation\InProcessRequests\Pages\ListInProcessRequests;
use App\Filament\Resources\Operation\UnattendedRequests\Pages\ListUnattendedRequests;
use App\Filament\Resources\Operation\UnattendedRequests\UnattendedRequestResource;
use App\Filament\Resources\ServiceRequests\Pages\ListServiceRequests;
use App\Models\Company;
use App\Models\ServiceRequest;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

beforeEach(function () {
    seedConfiguration();
    Mail::fake();
});

it('Sin asignar muestra pendientes y rechazadas sin operador, y deja tomarlas', function () {
    $operator = userWithRole('Operador');
    $pending = ServiceRequest::factory()->create();
    $rejected = ServiceRequest::factory()->status(ServiceRequestStatus::Rejected)->create();
    $taken = ServiceRequest::factory()->status(ServiceRequestStatus::InProcess)->create(['user_operador_id' => User::factory()]);

    actingAs($operator);
    livewire(ListUnattendedRequests::class)
        ->assertCanSeeTableRecords([$pending])
        ->assertCanNotSeeTableRecords([$taken])
        ->callAction(TestAction::make('take')->table($pending))
        ->set('activeTab', 'rejected')
        ->assertCanSeeTableRecords([$rejected])
        ->assertActionHidden(TestAction::make('take')->table($rejected));

    expect($pending->fresh()?->user_operador_id)->toBe($operator->id);
});

it('se rechaza desde En proceso, después de tomarla; en Sin asignar no aparece', function () {
    $operator = userWithRole('Operador');
    $pending = ServiceRequest::factory()->create();
    $mine = ServiceRequest::factory()->status(ServiceRequestStatus::InProcess)->create(['user_operador_id' => $operator->id]);

    actingAs($operator);
    livewire(ListUnattendedRequests::class)->assertActionDoesNotExist(TestAction::make('reject')->table($pending));

    livewire(ListInProcessRequests::class)
        ->callAction(TestAction::make('reject')->table($mine), ['reason' => 'Falta el RUT'])
        ->assertHasNoFormErrors();

    expect($mine->fresh()?->status)->toBe(ServiceRequestStatus::Rejected)
        ->and($mine->fresh()?->user_operador_id)->toBe($operator->id);
});

it('Sin asignar separa pendientes y rechazadas en pestañas, y el menú cuenta solo las pendientes', function () {
    $pending = ServiceRequest::factory()->count(2)->create();
    $rejected = ServiceRequest::factory()->status(ServiceRequestStatus::Rejected)->create();

    actingAs(userWithRole('Operador'));
    livewire(ListUnattendedRequests::class)
        ->assertCanSeeTableRecords($pending)->assertCanNotSeeTableRecords([$rejected])
        ->set('activeTab', 'rejected')
        ->assertCanSeeTableRecords([$rejected])->assertCanNotSeeTableRecords($pending);

    livewire(ListUnattendedRequests::class)->assertSeeHtml('alena-tab-warning')->assertSeeHtml('alena-tab-danger');

    expect(UnattendedRequestResource::getNavigationBadge())->toBe('2');
});

it('Sin asignar no muestra la respuesta de la IA ni el resultado; En proceso sí', function () {
    actingAs(userWithRole('Operador'));

    livewire(ListUnattendedRequests::class)
        ->assertTableColumnDoesNotExist('ai_response_status')
        ->assertTableColumnDoesNotExist('result');

    livewire(ListInProcessRequests::class)
        ->assertTableColumnExists('ai_response_status')
        ->assertTableColumnExists('result');
});

it('el Root también respeta el estado: no puede tomar una solicitud que no está pendiente', function () {
    $root = userWithRole('Root');
    $pending = ServiceRequest::factory()->create();
    $cancelled = ServiceRequest::factory()->status(ServiceRequestStatus::CancelledByClient)->create();
    $rejected = ServiceRequest::factory()->status(ServiceRequestStatus::Rejected)->create();

    expect($root->can('take', $pending))->toBeTrue()
        ->and($root->can('take', $cancelled))->toBeFalse()
        ->and($root->can('take', $rejected))->toBeFalse()
        ->and($root->can('operate', $cancelled))->toBeTrue();

    actingAs($root);
    livewire(ListUnattendedRequests::class)
        ->assertActionVisible(TestAction::make('take')->table($pending))
        ->set('activeTab', 'rejected')
        ->assertActionHidden(TestAction::make('take')->table($rejected));
});

it('las canceladas se ven: en Sin asignar las que nadie tomó y en Finalizadas separadas de las realizadas', function () {
    $operator = userWithRole('Operador');
    $cancelledByClient = ServiceRequest::factory()->status(ServiceRequestStatus::CancelledByClient)->create();
    $mineCancelled = ServiceRequest::factory()->status(ServiceRequestStatus::Cancelled)->create(['user_operador_id' => $operator->id]);
    $mineDone = ServiceRequest::factory()->status(ServiceRequestStatus::Done)->create(['user_operador_id' => $operator->id]);

    actingAs($operator);
    livewire(ListUnattendedRequests::class)
        ->assertCanNotSeeTableRecords([$cancelledByClient])
        ->set('activeTab', 'cancelled')
        ->assertCanSeeTableRecords([$cancelledByClient])
        ->assertActionHidden(TestAction::make('take')->table($cancelledByClient));

    livewire(ListFinishedRequests::class)
        ->assertCanSeeTableRecords([$mineDone])->assertCanNotSeeTableRecords([$mineCancelled])
        ->set('activeTab', 'cancelled')
        ->assertCanSeeTableRecords([$mineCancelled])->assertCanNotSeeTableRecords([$mineDone]);

    expect(UnattendedRequestResource::getNavigationBadge())->toBeNull();
});

it('En proceso y Finalizadas muestran solo las del operador', function () {
    $operator = userWithRole('Operador');
    $mine = ServiceRequest::factory()->status(ServiceRequestStatus::InProcess)->create(['user_operador_id' => $operator->id]);
    $other = ServiceRequest::factory()->status(ServiceRequestStatus::InProcess)->create(['user_operador_id' => userWithRole('Operador')->id]);
    $done = ServiceRequest::factory()->status(ServiceRequestStatus::Done)->create(['user_operador_id' => $operator->id, 'result' => 'Favorable']);

    actingAs($operator);
    livewire(ListInProcessRequests::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$other, $done]);
    livewire(ListFinishedRequests::class)->assertCanSeeTableRecords([$done])->assertCanNotSeeTableRecords([$mine]);
});

it('gestionar cierra la solicitud desde la bandeja', function () {
    $operator = userWithRole('Operador');
    $request = ServiceRequest::factory()->status(ServiceRequestStatus::InProcess)->create(['user_operador_id' => $operator->id]);

    actingAs($operator);
    livewire(ListInProcessRequests::class)
        ->callAction(TestAction::make('manage')->table($request), [
            'next' => 'Realizado', 'result' => 'Favorable con observación', 'is_pep' => true,
            'delivery' => 'url', 'report_url' => 'https://vixor.test/informe',
        ])
        ->assertHasNoFormErrors();

    $fresh = $request->fresh();

    expect($fresh?->status)->toBe(ServiceRequestStatus::Done)
        ->and($fresh?->result)->toBe('Favorable con observación');
});

it('gestionar guarda las notas internas, que vienen cargadas la próxima vez', function () {
    $operator = userWithRole('Operador');
    $request = ServiceRequest::factory()->status(ServiceRequestStatus::InProcess)->create(['user_operador_id' => $operator->id, 'operador_comment' => 'Nota anterior']);

    actingAs($operator);
    livewire(ListInProcessRequests::class)
        ->mountAction(TestAction::make('manage')->table($request))
        ->assertActionDataSet(['internal_notes' => 'Nota anterior'])
        ->fillForm(['next' => 'Realizado', 'delivery' => 'url'])
        ->fillForm([
            'result' => 'Favorable', 'report_url' => 'https://vixor.test/informe',
            'comment' => 'Para el cliente', 'internal_notes' => '  Llamar al proveedor antes de renovar  ',
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $fresh = $request->fresh();
    expect($fresh?->operador_comment)->toBe('Llamar al proveedor antes de renovar')
        ->and($fresh?->operador_to_customer_comment)->toContain('Para el cliente')
        ->and(Activity::query()->forSubject($request)->get()->toJson())->not->toContain('Llamar al proveedor');
});

it('las notas internas las ve el equipo que gestiona, no el cliente', function () {
    $operator = userWithRole('Operador');
    $client = userWithRole('Standard');
    $request = ServiceRequest::factory()->for($client)->status(ServiceRequestStatus::Done)->create([
        'user_operador_id' => $operator->id, 'result' => 'Favorable', 'operador_comment' => 'NOTA SOLO EQUIPO',
    ]);

    actingAs($operator);
    livewire(ListFinishedRequests::class)
        ->mountAction(TestAction::make('info')->table($request))
        ->assertMountedActionModalSee([__('ui.internal_notes.label'), 'NOTA SOLO EQUIPO']);

    actingAs($client);
    livewire(ListServiceRequests::class)
        ->mountAction(TestAction::make('info')->table($request))
        ->assertMountedActionModalDontSee('NOTA SOLO EQUIPO')
        ->assertMountedActionModalDontSee(__('ui.internal_notes.label'));

    expect(fn () => app(SaveInternalNotes::class)->handle($client, $request, 'intento'))->toThrow(AuthorizationException::class)
        ->and($request->fresh()?->operador_comment)->toBe('NOTA SOLO EQUIPO');
});

it('el Oficial solo ve las solicitudes de sus empresas asignadas', function () {
    $officer = userWithRole('Oficial de Cumplimiento');
    $company = Company::factory()->create();
    $officer->assignedCompanies()->attach($company);
    $assigned = ServiceRequest::factory()->for(User::factory()->for($company))->create();
    $other = ServiceRequest::factory()->create();

    actingAs($officer);
    livewire(ListUnattendedRequests::class)->assertCanSeeTableRecords([$assigned])->assertCanNotSeeTableRecords([$other]);
});

it('un cliente no entra a las bandejas', function () {
    actingAs(userWithRole('Standard'))->get('/operacion/sin-asignar')->assertForbidden();
});

it('la ventana de informes muestra el resultado en su color, si es PEP y los documentos para descargar', function () {
    $operator = userWithRole('Operador');
    $request = ServiceRequest::factory()->status(ServiceRequestStatus::Done)->create([
        'user_operador_id' => $operator->id, 'result' => 'Favorable', 'is_pep' => true,
        'operador_to_customer_comment' => '<p>Sin novedades</p><script>alert(1)</script>',
    ]);

    actingAs($operator);
    livewire(ListFinishedRequests::class)
        ->mountAction(TestAction::make('reports')->table($request))
        ->assertMountedActionModalSee([
            __('ui.reports_modal.result'),
            __('ui.reports_modal.pep_yes'),
            __('ui.reports_modal.concept_pdf'),
            __('ui.reports_modal.kinds.concept_pdf'),
            'Sin novedades',
        ])
        ->assertMountedActionModalSeeHtml('alena-report-green')
        ->assertMountedActionModalDontSeeHtml('<script>alert(1)</script>');
});

it('la ventana de información muestra al evaluado, su contacto, los comentarios y los documentos', function () {
    $operator = userWithRole('Operador');
    $request = ServiceRequest::factory()->status(ServiceRequestStatus::Done)->create([
        'user_operador_id' => $operator->id, 'name_of_the_evaluated' => 'ANA PRUEBA', 'city' => 'Medellín',
        'customer_comment' => 'Urgente por favor', 'operador_to_customer_comment' => '<p>Revisado</p><script>alert(1)</script>',
    ]);

    actingAs($operator);
    livewire(ListFinishedRequests::class)
        ->mountAction(TestAction::make('info')->table($request))
        ->assertMountedActionModalSee([
            'ANA PRUEBA', 'Medellín', 'Urgente por favor', 'Revisado',
            __('ui.info_modal.contact'), __('ui.info_modal.no_documents'),
        ])
        ->assertMountedActionModalSeeHtml('alena-report-green')
        ->assertMountedActionModalSeeHtml('alena-info-cards')
        ->assertMountedActionModalDontSeeHtml('<script>alert(1)</script>');
});

it('las bandejas muestran debajo del cliente quién pidió la solicitud, como en v1', function () {
    $operator = userWithRole('Operador');
    $client = userWithRole('Standard');
    $client->update(['name' => 'MARTA', 'lastname' => 'SOLICITANTE']);
    ServiceRequest::factory()->for($client)->create();

    actingAs($operator);
    livewire(ListUnattendedRequests::class)->assertSee('MARTA SOLICITANTE');
});
