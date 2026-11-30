<?php

use App\Enums\RequestValidity;
use App\Enums\ServiceRequestStatus;
use App\Models\ConceptVerification;
use App\Models\ServiceRequest;
use App\Services\ConceptPdf;
use App\Services\Concepts\ConceptVerifications;
use Illuminate\Support\Facades\View;

use function Pest\Laravel\get;
use function Pest\Laravel\travel;

beforeEach(fn () => seedConfiguration());

/** @param  array<string, mixed>  $attributes */
function verifiedRequest(array $attributes = []): ServiceRequest
{
    return ServiceRequest::factory()->for(userWithRole('Standard'))->status(ServiceRequestStatus::Done)->create([
        'result' => 'Favorable', 'is_pep' => false, 'name_of_the_evaluated' => 'Comercializadora Ejemplo S.A.S.',
        'identification_number' => '900123456', 'date_end_service' => now(), ...$attributes,
    ]);
}

/** @return array<string, mixed> */
function conceptViewData(ServiceRequest $request): array
{
    $data = [];
    View::composer('pdf.concept', function ($view) use (&$data) {
        $data = $view->getData();
    });
    app(ConceptPdf::class)->render($request);

    return $data;
}

it('el concepto lleva los datos, el resultado del catálogo, las fuentes, el pie legal y su código de verificación', function () {
    $request = verifiedRequest(['observacion' => 'Proveedor nuevo.']);

    $pdf = app(ConceptPdf::class)->render($request);
    $data = conceptViewData($request);
    $html = view('pdf.concept', $data)->render();

    expect($pdf)->toStartWith('%PDF')
        ->and($data['resultLabel'])->toBe('Favorable')
        ->and($data['verification']->code)->toMatch('/^AC-[2-9A-HJ-NP-Z]{4}-[2-9A-HJ-NP-Z]{4}$/')
        ->and($data['qr'])->toStartWith('data:image/')
        ->and($html)->toContain('COMERCIALIZADORA EJEMPLO S.A.S.', 'Listas vinculantes', 'Ley 1581 de 2012', 'Ley 527 de 1999', 'Proveedor nuevo.')
        ->and($html)->toContain(__('concept.verification'), $data['verification']->code)
        ->and($html)->not->toContain('VIXOR')
        ->and($html)->not->toContain('Vinculante')
        ->and($html)->not->toContain('Observaciones del analista')
        ->and($html)->not->toContain('&#10003;</td>');
});

it('el mismo concepto conserva su código; si cambia el resultado se emite otro y el anterior queda reemplazado', function () {
    $request = verifiedRequest();
    $first = app(ConceptVerifications::class)->current($request);

    expect(app(ConceptVerifications::class)->current($request->fresh())->code)->toBe($first->code);

    $request->update(['result' => 'Desfavorable']);
    $second = app(ConceptVerifications::class)->current($request->fresh());

    expect($second->code)->not->toBe($first->code)
        ->and($first->fresh()?->replaced_at)->not->toBeNull()
        ->and(ConceptVerification::query()->whereNull('replaced_at')->count())->toBe(1);
});

it('la página pública confirma un concepto vigente sin exponer el nombre ni el documento completos', function () {
    $request = verifiedRequest();
    $code = app(ConceptVerifications::class)->current($request)->code;

    get('/verificar')->assertOk()->assertSee(__('concept.verify.submit'));
    get('/verificar?codigo='.strtolower($code))->assertRedirect(route('concepts.verify.show', ['code' => $code]));

    get(route('concepts.verify.show', ['code' => $code]))->assertOk()
        ->assertSee(__('concept.verify.valid'))
        ->assertSee('COM••• EJE••• S.A.S.')
        ->assertSee('••••••456')
        ->assertSee('Favorable')
        ->assertDontSee('COMERCIALIZADORA')
        ->assertDontSee('900123456');
});

it('el concepto vale un año desde su emisión: lo dice el PDF y la verificación avisa cuando vence', function () {
    $request = verifiedRequest(['date_end_service' => now()->subMonths(2)]);
    $data = conceptViewData($request);
    $expires = $request->date_end_service->copy()->addMonthsNoOverflow(12)->timezone(config('compliance.display_timezone'))->format('d/m/Y');

    expect($data['expiresAt'])->toBe($expires)
        ->and(view('pdf.concept', $data)->render())->toContain(__('concept.valid_until', ['date' => $expires]));

    $code = $data['verification']->code;
    get(route('concepts.verify.show', ['code' => $code]))->assertSee(__('concept.verify.valid'))->assertSee($expires);

    travel(11)->months();
    get(route('concepts.verify.show', ['code' => $code]))->assertSee(__('concept.verify.expired'))->assertDontSee(__('concept.verify.valid_help', ['company' => config('branding.name'), 'date' => $expires]));
});

it('la columna Vigencia cuenta desde la emisión y no aplica a solicitudes sin concepto', function () {
    $pending = ServiceRequest::factory()->create(['created_at' => now()->subYears(2)]);
    $done = verifiedRequest(['created_at' => now()->subYears(2), 'date_end_service' => now()->subMonth()]);

    expect($pending->conceptIssuedAt())->toBeNull()
        ->and(RequestValidity::for($done->conceptIssuedAt()))->toBe(RequestValidity::Valid);
});

it('avisa si el código fue reemplazado o no existe', function () {
    $request = verifiedRequest();
    $old = app(ConceptVerifications::class)->current($request)->code;
    $request->update(['result' => 'Desfavorable']);
    app(ConceptVerifications::class)->current($request->fresh());

    get(route('concepts.verify.show', ['code' => $old]))->assertOk()->assertSee(__('concept.verify.replaced'));
    get(route('concepts.verify.show', ['code' => 'AC-ZZZZ-ZZZZ']))->assertOk()->assertSee(__('concept.verify.missing'));
});

it('limita los intentos por minuto para que no se adivinen códigos', function () {
    config(['security.rate_limits.concept_verify' => 3]);

    foreach (range(1, 3) as $i) {
        get('/verificar/AC-AAAA-AAA'.$i)->assertOk();
    }
    get('/verificar/AC-AAAA-AAA4')->assertTooManyRequests();
});
