<?php

use App\Actions\ServiceRequests\AiResponses;
use App\Enums\AiResponseStatus;
use App\Enums\ServiceRequestStatus;
use App\Models\ServiceRequest;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\postJson;

beforeEach(function () {
    seedConfiguration();
    Mail::fake();
    config(['services.alena_diligence.token' => 'token-de-prueba']);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function aiPayload(string $code, array $overrides = []): array
{
    return [
        'code' => $code,
        'no_vixor' => 4521,
        'concepto_final' => 'DESFAVORABLE',
        'requiere_revision_humana' => true,
        'resumen' => 'Coincidencia en lista restrictiva.',
        'conclusion' => 'Se recomienda no vincular.',
        'archivos' => [['url' => 'https://vixor.test/a.pdf'], 'https://vixor.test/b.pdf'],
        ...$overrides,
    ];
}

/* Mismo contrato que v1: ruta, cabecera X-Webhook-Token y cuerpo. */

it('recibe la respuesta en la misma ruta de v1', function () {
    $request = ServiceRequest::factory()->status(ServiceRequestStatus::InProcess)->create(['code' => 'OSR1']);

    postJson('/api/operaciones/service-request/ai-response/OSR1', aiPayload('OSR1'), ['X-Webhook-Token' => 'token-de-prueba'])
        ->assertOk()->assertJson(['message' => 'Respuesta recibida correctamente.']);

    $fresh = $request->fresh();

    expect($fresh?->ai_response_status)->toBe(AiResponseStatus::Pending)
        ->and($request->fresh()?->ai_response['concepto_final'])->toBe('DESFAVORABLE');
});

it('rechaza el token incorrecto, el código inexistente y el concepto desconocido', function () {
    ServiceRequest::factory()->create(['code' => 'OSR2']);

    postJson('/api/operaciones/service-request/ai-response/OSR2', aiPayload('OSR2'), ['X-Webhook-Token' => 'otro'])->assertUnauthorized();
    postJson('/api/operaciones/service-request/ai-response/NOEXISTE', aiPayload('NOEXISTE'), ['X-Webhook-Token' => 'token-de-prueba'])->assertNotFound();
    postJson('/api/operaciones/service-request/ai-response/OSR2', aiPayload('OSR2', ['concepto_final' => 'QUIZAS']), ['X-Webhook-Token' => 'token-de-prueba'])
        ->assertUnprocessable();
});

it('sin token configurado no acepta nada', function () {
    config(['services.alena_diligence.token' => null]);
    ServiceRequest::factory()->create(['code' => 'OSR3']);

    postJson('/api/operaciones/service-request/ai-response/OSR3', aiPayload('OSR3'), ['X-Webhook-Token' => ''])->assertUnauthorized();
});

it('aprobar cierra con el resultado traducido del catálogo, los archivos y el número Vixor', function () {
    $operator = userWithRole('Operador');
    $request = ServiceRequest::factory()->status(ServiceRequestStatus::InProcess)->create(['user_operador_id' => $operator->id]);
    app(AiResponses::class)->receive($request, aiPayload($request->code));

    app(AiResponses::class)->approve($operator, $request->fresh(), ['is_pep' => true]);

    $request->refresh();
    expect($request->status)->toBe(ServiceRequestStatus::Done)
        ->and($request->result)->toBe('Desfavorable')
        ->and($request->ai_response_status)->toBe(AiResponseStatus::Approved)
        ->and($request->num_consult)->toBe('4521')
        ->and($request->observacion)->toBe("Coincidencia en lista restrictiva.\n\nSe recomienda no vincular.")
        ->and($request->documents()->pluck('path')->all())->toBe(['https://vixor.test/a.pdf', 'https://vixor.test/b.pdf']);
});

it('REVISION se traduce a "Para revisión" (en v1 el enum de la base no lo aceptaba)', function () {
    expect(AiResponses::resultFor('REVISION'))->toBe('Para revisión');
});

it('rechazar la respuesta no cambia la solicitud', function () {
    $request = ServiceRequest::factory()->status(ServiceRequestStatus::InProcess)->create();
    app(AiResponses::class)->receive($request, aiPayload($request->code));

    app(AiResponses::class)->reject($request->fresh());

    $fresh = $request->fresh();

    expect($fresh?->status)->toBe(ServiceRequestStatus::InProcess)
        ->and($fresh?->ai_response_status)->toBe(AiResponseStatus::Rejected);
});
