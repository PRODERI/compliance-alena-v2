<?php

use App\Actions\ServiceRequests\CancelByOperator;
use App\Actions\ServiceRequests\CloseWithResult;
use App\Actions\ServiceRequests\IntensifyRequest;
use App\Actions\ServiceRequests\RejectRequest;
use App\Actions\ServiceRequests\ResetRequest;
use App\Actions\ServiceRequests\TakeRequest;
use App\Actions\ServiceRequests\UpdateReports;
use App\Enums\ServiceRequestStatus;
use App\Mail\ServiceRequests\ResultIssued;
use App\Mail\ServiceRequests\StatusChanged;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\travel;

beforeEach(function () {
    seedConfiguration();
    Mail::fake();
});

function inProcess(User $operator): ServiceRequest
{
    return ServiceRequest::factory()->status(ServiceRequestStatus::InProcess)->create(['user_operador_id' => $operator->id]);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function closeData(array $overrides = []): array
{
    return ['result' => 'Favorable', 'is_pep' => false, 'report_files' => ['informes/a.pdf', 'informes/b.pdf'], 'num_consult' => '777', ...$overrides];
}

it('el operador toma una pendiente y se avisa al cliente', function () {
    $operator = userWithRole('Operador');
    $request = ServiceRequest::factory()->create();

    app(TakeRequest::class)->handle($operator, $request);

    $fresh = $request->fresh();

    expect($fresh?->status)->toBe(ServiceRequestStatus::InProcess)
        ->and($fresh?->user_operador_id)->toBe($operator->id);
    Mail::assertQueued(StatusChanged::class, fn ($mail) => $mail->hasTo($request->user->email));
});

it('no se toma una solicitud que ya tiene operador', function () {
    $request = inProcess(userWithRole('Operador'));

    expect(fn () => app(TakeRequest::class)->handle(userWithRole('Operador'), $request))->toThrow(ValidationException::class);
});

it('rechaza con motivo sin etiquetas HTML', function () {
    $operator = userWithRole('Operador');
    $request = inProcess($operator);

    app(RejectRequest::class)->handle($operator, $request, '<p>Falta el <b>RUT</b></p>');

    $fresh = $request->fresh();

    expect($fresh?->status)->toBe(ServiceRequestStatus::Rejected)
        ->and($fresh?->operador_to_customer_comment)->toBe('Falta el RUT');
});

it('no se rechaza una solicitud que nadie ha tomado', function () {
    $request = ServiceRequest::factory()->create();

    expect(fn () => app(RejectRequest::class)->handle(userWithRole('Operador'), $request, 'Falta el RUT'))->toThrow(ValidationException::class);
});

it('cancela y devuelve al inicio', function () {
    $operator = userWithRole('Operador');
    $request = inProcess($operator);

    app(CancelByOperator::class)->handle($operator, $request, 'Duplicada');
    expect($request->fresh()?->status)->toBe(ServiceRequestStatus::Cancelled);

    app(ResetRequest::class)->handle($operator, $request->fresh());
    $fresh = $request->fresh();

    expect($fresh?->status)->toBe(ServiceRequestStatus::Pending)
        ->and($fresh?->user_operador_id)->toBeNull()
        ->and($fresh?->operador_to_customer_comment)->toBeNull();
});

it('intensifica con motivo y documentos pedidos, y conserva la fecha si se actualiza', function () {
    $operator = userWithRole('Operador');
    $request = inProcess($operator);

    app(IntensifyRequest::class)->handle($operator, $request, ['intensified_reason' => 'Alerta en listas', 'ddi_requested_docs' => 'Estados financieros']);
    $first = $request->fresh()?->intensified_at;

    travel(1)->days();
    app(IntensifyRequest::class)->handle($operator, $request->fresh(), ['ddi_requested_docs' => 'Estados financieros y RUT']);

    $fresh = $request->fresh();

    expect($fresh?->status)->toBe(ServiceRequestStatus::Intensified)
        ->and($fresh?->intensified_reason)->toBe('Alerta en listas')
        ->and($fresh?->ddi_requested_docs)->toBe('Estados financieros y RUT')
        ->and($request->fresh()?->intensified_at?->equalTo($first))->toBeTrue();
});

it('cierra con resultado, informes y aviso con el concepto', function () {
    $operator = userWithRole('Operador');
    $request = inProcess($operator);

    app(CloseWithResult::class)->handle($operator, $request, closeData());

    $request->refresh();
    expect($request->status)->toBe(ServiceRequestStatus::Done)
        ->and($request->result)->toBe('Favorable')
        ->and($request->is_pep)->toBeFalse()
        ->and($request->date_end_service)->not->toBeNull()
        ->and($request->documents()->where('kind', 'result_document')->pluck('path')->all())->toBe(['informes/a.pdf', 'informes/b.pdf']);
    Mail::assertQueued(ResultIssued::class, fn ($mail) => $mail->hasTo($request->user->email));
});

it('el informe puede ser un enlace', function () {
    $operator = userWithRole('Operador');
    $request = inProcess($operator);

    app(CloseWithResult::class)->handle($operator, $request, closeData(['report_files' => null, 'report_url' => 'https://vixor.test/informe/1']));

    expect($request->documents()->sole()->only(['disk', 'path']))->toBe(['disk' => 'url', 'path' => 'https://vixor.test/informe/1']);
});

it('solo acepta los resultados que el catálogo deja elegir al operador', function () {
    $operator = userWithRole('Operador');

    expect(fn () => app(CloseWithResult::class)->handle($operator, inProcess($operator), closeData(['result' => 'Sin Definir'])))
        ->toThrow(ValidationException::class);
});

it('no se cierra una solicitud que no está en proceso', function () {
    expect(fn () => app(CloseWithResult::class)->handle(userWithRole('Operador'), ServiceRequest::factory()->create(), closeData()))
        ->toThrow(ValidationException::class);
});

it('corrige los informes de una solicitud realizada', function () {
    $operator = userWithRole('Operador');
    $request = inProcess($operator);
    app(CloseWithResult::class)->handle($operator, $request, closeData());

    app(UpdateReports::class)->handle($operator, $request->fresh(), ['report_files' => ['informes/nuevo.pdf'], 'num_consult' => '888']);

    expect($request->fresh()?->num_consult)->toBe('888')
        ->and($request->documents()->where('kind', 'result_document')->pluck('path')->all())->toBe(['informes/nuevo.pdf']);
});
