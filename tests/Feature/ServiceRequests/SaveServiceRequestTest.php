<?php

use App\Actions\ServiceRequests\CancelByClient;
use App\Actions\ServiceRequests\SaveServiceRequest;
use App\Actions\ServiceRequests\UploadDdiDocuments;
use App\Enums\ServiceRequestStatus;
use App\Jobs\SendServiceRequestWebhook;
use App\Mail\ServiceRequests\Created;
use App\Mail\ServiceRequests\DdiDocumentsUploaded;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    seedConfiguration();
    Mail::fake();
    Queue::fake();
});

/**
 * Solicitud válida para un Proveedor persona natural (pide documento de identidad, RUT y formato de conocimiento).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function requestData(array $overrides = []): array
{
    return [
        'type_service' => 'Debida Diligencia',
        'type_document' => 'Cedula de Ciudadania',
        'identification_number' => '1032456789',
        'name_of_the_evaluated' => 'josé peña',
        'person_type' => 'Natural',
        'counterparty' => 'Proveedor',
        'city' => 'Bogotá',
        'documents' => [
            'identification_document_file' => 'CONSULTORES/X/cedula.pdf',
            'rut_file' => 'CONSULTORES/X/rut.pdf',
            'knowledge_format_file' => 'CONSULTORES/X/formato.pdf',
        ],
        ...$overrides,
    ];
}

/** @param  array<string, mixed>  $data */
function save(User $user, array $data, ?ServiceRequest $request = null): ServiceRequest
{
    return app(SaveServiceRequest::class)->handle($user, $data, $request);
}

describe('crear', function () {
    it('crea la solicitud con código, documentos y aviso a quien tiene el permiso', function () {
        $operator = userWithRole('Operador');
        $client = userWithRole('Standard');

        $request = save($client, requestData());

        expect($request->code)->toStartWith('OSR')
            ->and($request->status)->toBe(ServiceRequestStatus::Pending)
            ->and($request->result)->toBe('Sin Definir')
            ->and($request->name_of_the_evaluated)->toBe('JOSÉ PEÑA')
            ->and($request->documents()->pluck('path', 'kind')->all())->toHaveCount(3);

        Mail::assertQueued(Created::class, fn (Created $mail) => $mail->hasTo($operator->email));
        Queue::assertPushed(SendServiceRequestWebhook::class, fn (SendServiceRequestWebhook $job) => $job->serviceRequest->is($request));
    });

    it('exige los documentos obligatorios de la contraparte', function () {
        expect(fn () => save(userWithRole('Standard'), requestData(['documents' => ['rut_file' => 'x.pdf']])))
            ->toThrow(ValidationException::class);
    });

    it('no acepta documentos ocultos para la contraparte', function () {
        $data = requestData();
        $data['documents']['vixor_file'] = 'vixor.pdf';

        expect(fn () => save(userWithRole('Standard'), $data))->toThrow(ValidationException::class);
    });

    it('valida la identificación con las reglas del catálogo', function () {
        expect(fn () => save(userWithRole('Standard'), requestData(['type_document' => 'NIT', 'identification_number' => '12345'])))
            ->toThrow(ValidationException::class);
        expect(fn () => save(userWithRole('Standard'), requestData(['identification_number' => '12.345.678'])))
            ->toThrow(ValidationException::class);
    });

    it('no deja pedir un servicio que la empresa no contrató', function () {
        $client = userWithRole('Standard');
        $client->company->services()->create(['service_type' => 'Debida Diligencia']);

        expect(fn () => save($client, requestData(['type_service' => 'Debida Diligencia Intensificada', 'counterparty' => 'Cliente DDI'])))
            ->toThrow(ValidationException::class);
    });

    it('guarda la descripción de la contraparte Otros (en v1 se perdía)', function () {
        $data = requestData(['counterparty' => 'Otros', 'counterparty_detail' => 'Arrendador']);
        $data['documents'] = ['knowledge_format_file' => 'f.pdf', 'identification_document_file' => 'c.pdf'];

        $request = save(userWithRole('Standard'), $data);

        expect($request->counterparty)->toBe('Otros')->and($request->counterparty_detail)->toBe('Arrendador');
    });

    it('guarda los miembros de una persona jurídica', function () {
        $data = requestData([
            'type_document' => 'NIT',
            'identification_number' => '900123456',
            'person_type' => 'Juridica',
            'members' => [
                ['type_document' => 'Cedula de Ciudadania', 'identification_number' => '123', 'name' => 'ana', 'role' => 'representante legal '],
            ],
        ]);
        $data['documents'] = ['knowledge_format_file' => 'f.pdf', 'rut_file' => 'r.pdf', 'chamber_commerce_file' => 'cc.pdf', 'identification_document_file' => 'c.pdf', 'shareholding_composition_file' => 's.pdf'];

        $request = save(userWithRole('Standard'), $data);

        $member = $request->members()->sole();

        expect($member->name)->toBe('ANA')->and($member->role)->toBe('representante legal ');
    });

    it('quien no crea solicitudes no puede', function () {
        expect(fn () => save(userWithRole('Empleados'), requestData()))->toThrow(AuthorizationException::class);
    });
});

describe('corregir y cancelar', function () {
    it('corregir una rechazada la devuelve a Pendiente sin correo ni webhook', function () {
        $client = userWithRole('Standard');
        $request = save($client, requestData());
        $request->update(['status' => ServiceRequestStatus::Rejected]);
        Mail::fake();
        Queue::fake();

        $data = requestData(['city' => 'Medellín']);
        $data['documents'] = [];
        $request = save($client, $data, $request);

        expect($request->status)->toBe(ServiceRequestStatus::Pending)->and($request->city)->toBe('Medellín')
            ->and($request->documents()->count())->toBe(3);
        Mail::assertNothingQueued();
        Queue::assertNothingPushed();
    });

    it('no se corrige una solicitud en proceso', function () {
        $client = userWithRole('Standard');
        $request = save($client, requestData());
        $request->update(['status' => ServiceRequestStatus::InProcess]);

        expect(fn () => save($client, requestData(), $request))->toThrow(ValidationException::class);
    });

    it('el cliente cancela solo si está pendiente', function () {
        $request = save(userWithRole('Standard'), requestData());

        expect(app(CancelByClient::class)->handle($request)->status)->toBe(ServiceRequestStatus::CancelledByClient);
        expect(fn () => app(CancelByClient::class)->handle($request))->toThrow(ValidationException::class);
    });
});

describe('documentos DDI', function () {
    it('el cliente adjunta una sola vez y se avisa al operador', function () {
        $client = userWithRole('Standard');
        $operator = userWithRole('Operador');
        $request = save($client, requestData());
        $request->update([
            'status' => ServiceRequestStatus::Intensified,
            'user_operador_id' => $operator->id,
            'ddi_requested_docs' => 'Estados financieros 2025',
        ]);

        app(UploadDdiDocuments::class)->handle($client, $request, ['ddi/a.pdf', 'ddi/b.pdf']);

        expect($request->fresh()?->ddi_docs_uploaded_at)->not->toBeNull()
            ->and($request->documents()->where('kind', 'ddi_additional_files')->count())->toBe(2);
        Mail::assertQueued(DdiDocumentsUploaded::class, fn ($mail) => $mail->hasTo($operator->email));

        expect(fn () => app(UploadDdiDocuments::class)->handle($client, $request, ['ddi/c.pdf']))->toThrow(ValidationException::class);
    });
});
