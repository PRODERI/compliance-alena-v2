<?php

use App\Jobs\SendServiceRequestWebhook;
use App\Models\ServiceRequest;
use App\Services\ServiceRequests\LegacyShape;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => seedConfiguration());

/* Contrato con Alena Diligence: mismas claves y misma forma de formats y members que v1. */

it('envía el payload con la forma de v1', function () {
    config(['services.alena_diligence.webhook_url' => 'https://diligence.test/webhook']);
    Http::fake(['diligence.test/*' => Http::response(['ok' => true])]);

    $request = ServiceRequest::factory()->create(['code' => 'OSR123']);
    $request->documents()->create(['kind' => 'rut_file', 'source_key' => 'u-1', 'disk' => 's3', 'path' => 'CONSULTORES/A/rut.pdf']);
    $request->documents()->create(['kind' => 'rut_file', 'source_key' => 'u-2', 'position' => 1, 'disk' => 's3', 'path' => 'CONSULTORES/A/rut-2.pdf']);
    $request->documents()->create(['kind' => 'ddi_additional_files', 'source_shape' => 'list', 'disk' => 's3', 'path' => 'ddi/1.pdf', 'position' => 0]);
    $request->documents()->create(['kind' => 'ddi_additional_files', 'source_shape' => 'list', 'disk' => 's3', 'path' => 'ddi/2.pdf', 'position' => 1]);
    $request->documents()->create(['kind' => 'result_document', 'disk' => 's3', 'path' => 'informe.pdf']);
    $request->members()->create(['repeater_key' => 'abc-1', 'name' => 'ANA', 'role' => 'accionista ', 'type_document' => 'NIT', 'identification_number' => '1']);

    (new SendServiceRequestWebhook($request))->handle(app(LegacyShape::class));

    Http::assertSent(function ($sent) {
        $payload = $sent->data();

        return $sent->url() === 'https://diligence.test/webhook'
            && array_keys($payload) === [
                'code', 'type_service', 'counterparty', 'name_of_the_evaluated', 'identification_number', 'type_document',
                'person_type', 'workstation', 'phone_1', 'phone_2', 'address', 'city', 'customer_comment', 'status',
                'formats', 'members', 'created_at', 'company',
            ]
            && $payload['code'] === 'OSR123'
            && $payload['status'] === 'Pendiente'
            && $payload['formats'] === ['rut_file' => ['u-1' => 'CONSULTORES/A/rut.pdf', 'u-2' => 'CONSULTORES/A/rut-2.pdf'], 'ddi_additional_files' => ['ddi/1.pdf', 'ddi/2.pdf']]
            && $payload['members'] === ['abc-1' => ['type_document' => 'NIT', 'identification_number' => '1', 'name' => 'ANA', 'role' => 'accionista ']]
            && array_keys($payload['company']) === ['id', 'name'];
    });
});

it('no envía nada si el webhook no está configurado', function () {
    config(['services.alena_diligence.webhook_url' => null]);
    Http::fake();

    (new SendServiceRequestWebhook(ServiceRequest::factory()->create()))->handle(app(LegacyShape::class));

    Http::assertNothingSent();
});
