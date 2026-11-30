<?php

use App\Actions\ServiceRequests\CancelByClient;
use App\Actions\ServiceRequests\SaveServiceRequest;
use App\Actions\ServiceRequests\UploadDdiDocuments;
use App\Enums\ServiceRequestStatus;
use App\Filament\Resources\ServiceRequests\Pages\EditServiceRequest;
use App\Jobs\SendServiceRequestWebhook;
use App\Mail\ServiceRequests\Created;
use App\Mail\ServiceRequests\DdiDocumentsUploaded;
use App\Models\Company;
use App\Models\CounterpartyType;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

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
        'address' => 'Calle 1 # 2-3',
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

    it('exige la dirección del evaluado', function () {
        expect(fn () => save(userWithRole('Standard'), requestData(['address' => ''])))
            ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey('address'));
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
            'legal_representative_name' => 'ana gómez',
            'legal_representative_identification' => '52123456',
            'members' => [
                ['type_document' => 'Cedula de Ciudadania', 'identification_number' => '123', 'name' => 'ana', 'role' => 'representante legal '],
            ],
        ]);
        $data['documents'] = ['knowledge_format_file' => 'f.pdf', 'rut_file' => 'r.pdf', 'chamber_commerce_file' => 'cc.pdf', 'identification_document_file' => 'c.pdf', 'shareholding_composition_file' => 's.pdf'];

        $request = save(userWithRole('Standard'), $data);

        $member = $request->members()->sole();

        expect($member->name)->toBe('ANA')->and($member->role)->toBe('representante legal ');
    });

    it('pide el representante legal a Cliente y Proveedor persona jurídica', function () {
        $data = requestData(['type_document' => 'NIT', 'identification_number' => '900123456', 'person_type' => 'Juridica']);
        $data['documents'] = ['knowledge_format_file' => 'f.pdf', 'rut_file' => 'r.pdf', 'chamber_commerce_file' => 'cc.pdf', 'identification_document_file' => 'c.pdf', 'shareholding_composition_file' => 's.pdf'];

        expect(fn () => save(userWithRole('Standard'), $data))
            ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKeys(['legal_representative_name', 'legal_representative_identification']));

        $request = save(userWithRole('Standard'), [...$data, 'legal_representative_name' => ' ana gómez ', 'legal_representative_identification' => ' 52123456 ']);

        expect($request->legal_representative_name)->toBe('ANA GÓMEZ')
            ->and($request->legal_representative_identification)->toBe('52123456');
    });

    it('no pide ni guarda el representante legal en los demás casos', function () {
        $request = save(userWithRole('Standard'), requestData([
            'legal_representative_name' => 'no aplica',
            'legal_representative_identification' => '1',
        ]));

        expect($request->person_type)->toBe('Natural')
            ->and($request->legal_representative_name)->toBeNull()
            ->and($request->legal_representative_identification)->toBeNull();
    });

    it('la contraparte decide para qué tipos de persona se pide el representante legal', function () {
        CounterpartyType::query()->where('name', 'Proveedor')->update(['legal_representative_person_types' => null]);
        $data = requestData(['type_document' => 'NIT', 'identification_number' => '900123456', 'person_type' => 'Juridica']);
        $data['documents'] = ['knowledge_format_file' => 'f.pdf', 'rut_file' => 'r.pdf', 'chamber_commerce_file' => 'cc.pdf', 'identification_document_file' => 'c.pdf', 'shareholding_composition_file' => 's.pdf'];

        expect(save(userWithRole('Standard'), $data)->legal_representative_name)->toBeNull();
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

describe('rechazadas: corregir sin duplicar', function () {
    it('al corregir conserva los documentos y solo reemplaza el tipo que se sube', function () {
        $client = userWithRole('Standard');
        $request = save($client, requestData());
        $request->documents()->create(['kind' => 'rut_file', 'source_key' => 'k2', 'source_shape' => 'object', 'disk' => 'local', 'path' => 'CONSULTORES/X/rut-2.pdf', 'original_name' => 'rut-2.pdf']);
        $kept = $request->documents()->where('kind', '!=', 'identification_document_file')->pluck('id')->sort()->values()->all();
        $request->update(['status' => ServiceRequestStatus::Rejected, 'operador_to_customer_comment' => 'La cédula no se lee']);

        $data = requestData();
        $data['documents'] = ['identification_document_file' => 'CONSULTORES/X/cedula-nueva.pdf', 'rut_file' => 'CONSULTORES/X/rut.pdf'];
        $request = save($client, $data, $request);

        expect($request->status)->toBe(ServiceRequestStatus::Pending)
            ->and($request->documents()->where('kind', 'rut_file')->count())->toBe(2)
            ->and($request->documents()->where('kind', 'identification_document_file')->value('path'))->toBe('CONSULTORES/X/cedula-nueva.pdf')
            ->and($request->documents()->where('kind', '!=', 'identification_document_file')->pluck('id')->sort()->values()->all())->toBe($kept)
            ->and(Activity::query()->where('subject_id', $request->id)->where('event', 'corrected')->exists())->toBeTrue();
    });

    it('no deja crear otra solicitud de la misma persona mientras haya una rechazada o en curso en la empresa', function (ServiceRequestStatus $status) {
        $company = Company::factory()->create();
        $first = save(userWithRole('Standard', $company), requestData());
        $first->update(['status' => $status]);

        expect(fn () => save(userWithRole('Standard', $company), requestData()))
            ->toThrow(ValidationException::class, $first->code);
    })->with([
        'rechazada' => ServiceRequestStatus::Rejected,
        'pendiente' => ServiceRequestStatus::Pending,
        'en proceso' => ServiceRequestStatus::InProcess,
        'intensificada' => ServiceRequestStatus::Intensified,
    ]);

    it('sí deja crear otra si la anterior está realizada o cancelada, o es de otra empresa', function (ServiceRequestStatus $status) {
        $company = Company::factory()->create();
        save(userWithRole('Standard', $company), requestData())->update(['status' => $status]);
        save(userWithRole('Standard'), requestData());

        expect(save(userWithRole('Standard', $company), requestData())->status)->toBe(ServiceRequestStatus::Pending);
    })->with([
        'realizada' => ServiceRequestStatus::Done,
        'cancelada por el cliente' => ServiceRequestStatus::CancelledByClient,
        'cancelada' => ServiceRequestStatus::Cancelled,
    ]);

    it('el cliente puede cancelar una rechazada para liberar a la persona', function () {
        $client = userWithRole('Standard');
        $request = save($client, requestData());
        $request->update(['status' => ServiceRequestStatus::Rejected]);

        expect(app(CancelByClient::class)->handle($request)->status)->toBe(ServiceRequestStatus::CancelledByClient)
            ->and(save($client, requestData())->status)->toBe(ServiceRequestStatus::Pending);
    });

    it('la pantalla de corregir muestra el motivo del rechazo y lo que ya está cargado', function () {
        $client = userWithRole('Standard');
        $request = save($client, requestData());
        $request->update(['status' => ServiceRequestStatus::Rejected, 'operador_to_customer_comment' => 'Falta la firma del formato']);

        actingAs($client);
        livewire(EditServiceRequest::class, ['record' => $request->getRouteKey()])
            ->assertSee(__('ui.correction.rejected_title'))
            ->assertSee('Falta la firma del formato')
            ->assertSee('rut.pdf');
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
