<?php

use App\Actions\ServiceRequests\CloseWithResult;
use App\Actions\ServiceRequests\SaveServiceRequest;
use App\Actions\ServiceRequests\TakeRequest;
use App\Enums\ServiceRequestStatus;
use App\Filament\Pages\RequestHistory;
use App\Http\Controllers\ConceptController;
use App\Mail\ServiceRequests\ResultIssued;
use App\Models\ServiceRequest;
use App\Services\ConceptPdf;
use App\Services\ServiceRequests\ServiceRequestTimeline;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Livewire\livewire;

beforeEach(function () {
    seedConfiguration();
    Mail::fake();
    Queue::fake();
});

function doneRequest(): ServiceRequest
{
    return ServiceRequest::factory()->for(userWithRole('Standard'))->status(ServiceRequestStatus::Done)->create([
        'result' => 'Favorable', 'is_pep' => false, 'num_consult' => '55', 'date_end_service' => now(),
    ]);
}

describe('concepto', function () {
    it('genera el PDF del concepto', function () {
        expect(app(ConceptPdf::class)->render(doneRequest()))->toStartWith('%PDF');
    });

    it('el cliente lo descarga con enlace firmado y queda registrada la lectura', function () {
        $request = doneRequest();

        actingAs($request->user)->get(ConceptController::signedUrl($request))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');

        expect($request->reads()->count())->toBe(1);
    });

    it('Abrir muestra el concepto en el navegador y Descargar lo descarga', function () {
        $request = doneRequest();
        actingAs($request->user);

        expect(get(ConceptController::signedUrl($request, inline: true))->assertOk()->headers->get('Content-Disposition'))->toStartWith('inline')
            ->and(get(ConceptController::signedUrl($request))->assertOk()->headers->get('Content-Disposition'))->toStartWith('attachment');
    });

    it('si el Oficial cargó su concepto, se entrega ese', function () {
        Storage::fake('local');
        Storage::disk('local')->put('conceptos/oficial.pdf', '%PDF-oficial');
        $request = doneRequest();
        $request->documents()->create(['kind' => 'custom_concept_document', 'disk' => 'local', 'path' => 'conceptos/oficial.pdf']);

        actingAs($request->user)->get(ConceptController::signedUrl($request))->assertOk()->assertDownload('oficial.pdf');
    });

    it('no hay concepto si la solicitud no está realizada', function () {
        $request = ServiceRequest::factory()->for(userWithRole('Standard'))->create();

        actingAs($request->user)->get(ConceptController::signedUrl($request))->assertNotFound();
    });

    it('el correo de resultado adjunta el concepto', function () {
        $mail = new ResultIssued(doneRequest());

        expect($mail->attachments())->toHaveCount(1);
    });
});

describe('historial', function () {
    it('arma el ciclo de vida en orden y con quién lo hizo', function () {
        $client = userWithRole('Standard');
        $operator = userWithRole('Operador');
        $request = app(SaveServiceRequest::class)->handle($client, [
            'type_service' => 'Debida Diligencia', 'type_document' => 'Cedula de Ciudadania', 'identification_number' => '1032456789',
            'name_of_the_evaluated' => 'Ana', 'person_type' => 'Natural', 'counterparty' => 'Proveedor', 'address' => 'Calle 1 # 2-3', 'city' => 'Cali',
            'documents' => ['identification_document_file' => 'a.pdf', 'rut_file' => 'b.pdf', 'knowledge_format_file' => 'c.pdf'],
        ]);

        actingAs($operator);
        app(TakeRequest::class)->handle($operator, $request);
        app(CloseWithResult::class)->handle($operator, $request->fresh(), ['result' => 'Favorable', 'is_pep' => false, 'report_files' => ['r.pdf']]);

        $titles = collect(app(ServiceRequestTimeline::class)->for($request))->pluck('title')->all();

        expect($titles)->toContain('Solicitud creada', 'Operador asignado', 'Se emitió el concepto', 'Resultado registrado');
        expect(collect(app(ServiceRequestTimeline::class)->for($request, withHistoryOnly: true))->firstWhere('title', 'Operador asignado')['user'])->toBe($operator->fullName());
    });

    it('el Seguimiento no nombra al operador, ni siquiera a quien opera; el Historial sí', function () {
        $client = userWithRole('Standard');
        $operator = userWithRole('Operador');
        $request = ServiceRequest::factory()->for($client)->create();
        actingAs($operator);
        app(TakeRequest::class)->handle($operator, $request);

        foreach ([$client, $operator, userWithRole('Root')] as $viewer) {
            $events = collect(app(ServiceRequestTimeline::class)->for($request->fresh(), $viewer));

            expect($events->firstWhere('title', 'Operador asignado')['user'])->toBe(__('ui.tracking.team'))
                ->and($events->pluck('user')->all())->not->toContain($operator->fullName());
        }

        expect(collect(app(ServiceRequestTimeline::class)->for($request->fresh(), $operator, withHistoryOnly: true))->firstWhere('title', 'Operador asignado')['user'])
            ->toBe($operator->fullName());
    });

    it('una solicitud anterior al historial usa las fechas guardadas', function () {
        $request = ServiceRequest::factory()->status(ServiceRequestStatus::Rejected)->create(['operador_to_customer_comment' => 'Documentos ilegibles']);
        Activity::query()->delete();

        $events = collect(app(ServiceRequestTimeline::class)->for($request));

        expect($events->pluck('title')->all())->toBe(['Solicitud creada', 'Solicitud rechazada'])
            ->and($events->last()['approximate'])->toBeTrue()
            ->and($events->last()['detail'])->toBe('Motivo: Documentos ilegibles');
    });

    it('solo entra quien tiene el permiso del historial y busca por documento', function () {
        $request = ServiceRequest::factory()->create(['identification_number' => '987654321']);

        actingAs(userWithRole('Operador'))->get('/historial-solicitudes')->assertForbidden();

        actingAs(userWithRole('Root'));
        livewire(RequestHistory::class)
            ->assertCanNotSeeTableRecords([$request])
            ->searchTable('9876')
            ->assertCanSeeTableRecords([$request])
            ->mountAction(TestAction::make('timeline')->table($request))
            ->assertActionMounted(TestAction::make('timeline')->table($request));
    });
});

it('el correo de resultado lleva la identidad de Alena: franja del semáforo, resultado en su color y pie común', function () {
    $request = ServiceRequest::factory()->status(ServiceRequestStatus::Done)->create(['result' => 'Favorable', 'is_pep' => false]);

    $html = (new ResultIssued($request))->render();

    expect($html)
        ->toContain((string) config('branding.colors.green'), (string) config('branding.colors.yellow'), (string) config('branding.colors.red'))
        ->toContain('border-left: 6px solid '.config('branding.colors.green'))
        ->toContain('Favorable')
        ->toContain(__('mail.footer.automatic'))
        ->toContain('#17222e');
});
