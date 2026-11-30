<?php

use App\Actions\ServiceRequests\RejectRequest;
use App\Actions\ServiceRequests\SaveServiceRequest;
use App\Actions\ServiceRequests\TakeRequest;
use App\Enums\ServiceRequestStatus;
use App\Filament\Resources\Operation\InProcessRequests\InProcessRequestResource;
use App\Filament\Resources\Operation\InProcessRequests\Pages\ListInProcessRequests;
use App\Filament\Resources\Operation\UnattendedRequests\Pages\ListUnattendedRequests;
use App\Mail\ServiceRequests\CorrectedByClient;
use App\Mail\ServiceRequests\RejectionReminder;
use App\Mail\ServiceRequests\StatusChanged;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\ServiceRequests\ServiceRequestTimeline;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\travel;
use function Pest\Livewire\livewire;

beforeEach(function () {
    seedConfiguration();
    Mail::fake();
});

/** Solicitud válida para un Proveedor persona natural, creada por $client. */
function rejectedFlowRequest(User $client): ServiceRequest
{
    return app(SaveServiceRequest::class)->handle($client, [
        'type_service' => 'Debida Diligencia', 'type_document' => 'Cedula de Ciudadania', 'identification_number' => '1032456789',
        'name_of_the_evaluated' => 'josé peña', 'person_type' => 'Natural', 'counterparty' => 'Proveedor', 'address' => 'Calle 1 # 2-3', 'city' => 'Bogotá',
        'documents' => [
            'identification_document_file' => 'CONSULTORES/X/cedula.pdf',
            'rut_file' => 'CONSULTORES/X/rut.pdf',
            'knowledge_format_file' => 'CONSULTORES/X/formato.pdf',
        ],
    ]);
}

/** @return list<string> */
function timelineTitles(ServiceRequest $request, bool $withHistoryOnly): array
{
    return array_column(app(ServiceRequestTimeline::class)->for($request, withHistoryOnly: $withHistoryOnly), 'title');
}

it('al rechazar queda a nombre del operador, en su bandeja En proceso y no en Sin asignar', function () {
    $operator = userWithRole('Operador');
    $request = rejectedFlowRequest(userWithRole('Standard'));

    app(TakeRequest::class)->handle($operator, $request);
    app(RejectRequest::class)->handle($operator, $request->refresh(), 'Falta la firma del formato de conocimiento');
    $request->refresh();

    expect($request->user_operador_id)->toBe($operator->id)
        ->and($request->rejected_at)->not->toBeNull();
    Mail::assertQueued(StatusChanged::class);

    actingAs($operator);
    livewire(ListUnattendedRequests::class)->set('activeTab', 'rejected')->assertCanNotSeeTableRecords([$request]);
    livewire(ListInProcessRequests::class)->set('activeTab', 'rejected')->assertCanSeeTableRecords([$request]);

    // El menú cuenta solo lo que hay que trabajar: la rechazada espera al cliente.
    expect(InProcessRequestResource::getNavigationBadge())->toBeNull();
});

it('al corregirla vuelve a En proceso con el mismo operador, se le avisa y todo queda en el seguimiento', function () {
    $operator = userWithRole('Operador');
    $client = userWithRole('Standard');
    $request = rejectedFlowRequest($client);
    app(TakeRequest::class)->handle($operator, $request);
    app(RejectRequest::class)->handle($operator, $request->refresh(), 'Falta la firma del formato de conocimiento');

    $corrected = app(SaveServiceRequest::class)->handle($client, [
        ...$request->only(['type_service', 'type_document', 'identification_number', 'name_of_the_evaluated', 'person_type', 'counterparty', 'address', 'city']),
        'documents' => ['knowledge_format_file' => 'CONSULTORES/X/formato-firmado.pdf'],
    ], $request->refresh());

    expect($corrected->status)->toBe(ServiceRequestStatus::InProcess)
        ->and($corrected->user_operador_id)->toBe($operator->id);
    Mail::assertQueued(CorrectedByClient::class, fn (CorrectedByClient $mail) => $mail->hasTo($operator->email));

    $internal = timelineTitles($corrected, withHistoryOnly: true);
    expect($internal)->toContain('Solicitud rechazada', 'El cliente corrigió la solicitud', 'Se avisó por correo al operador que la solicitud fue corregida');

    $reason = collect(app(ServiceRequestTimeline::class)->for($corrected))->firstWhere('title', 'Solicitud rechazada')['detail'] ?? null;
    expect($reason)->toBe('Motivo: Falta la firma del formato de conocimiento')
        ->and(timelineTitles($corrected, withHistoryOnly: false))->not->toContain('Se avisó por correo al operador que la solicitud fue corregida');
});

it('una rechazada sin operador (de v1) vuelve a Pendiente al corregirla y no avisa a nadie', function () {
    $client = userWithRole('Standard');
    $request = rejectedFlowRequest($client);
    $request->update(['status' => ServiceRequestStatus::Rejected]);

    $corrected = app(SaveServiceRequest::class)->handle($client, [
        ...$request->only(['type_service', 'type_document', 'identification_number', 'name_of_the_evaluated', 'person_type', 'counterparty', 'address', 'city']),
        'documents' => [],
    ], $request->refresh());

    expect($corrected->status)->toBe(ServiceRequestStatus::Pending)->and($corrected->user_operador_id)->toBeNull();
    Mail::assertNotQueued(CorrectedByClient::class);
});

it('recuerda al cliente cada 24 h mientras siga rechazada, y lo deja en el historial', function () {
    $client = userWithRole('Standard');
    $request = rejectedFlowRequest($client);
    $operator = userWithRole('Operador');
    app(TakeRequest::class)->handle($operator, $request);
    app(RejectRequest::class)->handle($operator, $request->refresh(), 'Falta el RUT actualizado');

    Artisan::call('service-requests:remind-rejected');
    Mail::assertNotQueued(RejectionReminder::class);

    travel(25)->hours();
    Artisan::call('service-requests:remind-rejected');
    Artisan::call('service-requests:remind-rejected');
    Mail::assertQueued(RejectionReminder::class, 1);
    Mail::assertQueued(RejectionReminder::class, fn (RejectionReminder $mail) => $mail->hasTo($client->email));

    travel(24)->hours();
    Artisan::call('service-requests:remind-rejected');
    Mail::assertQueued(RejectionReminder::class, 2);

    expect(collect(timelineTitles($request->refresh(), withHistoryOnly: true))->filter(fn (string $title) => $title === 'Se le recordó al cliente corregir la solicitud rechazada'))->toHaveCount(2)
        ->and(timelineTitles($request, withHistoryOnly: false))->not->toContain('Se le recordó al cliente corregir la solicitud rechazada');
});

it('no recuerda las rechazadas que vienen de v1 ni las que ya se corrigieron', function () {
    $client = userWithRole('Standard');
    $legacy = rejectedFlowRequest($client);
    $legacy->update(['status' => ServiceRequestStatus::Rejected]);

    $fixed = ServiceRequest::factory()->for($client)->status(ServiceRequestStatus::InProcess)->create(['rejected_at' => now()->subDays(3)]);

    travel(3)->days();
    Artisan::call('service-requests:remind-rejected');

    Mail::assertNotQueued(RejectionReminder::class);
    expect($fixed->refresh()->rejection_reminders_sent)->toBe(0);
});
