<?php

use App\Enums\ServiceRequestStatus;
use App\Exports\ServiceRequestsReport;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestDocument;
use App\Services\DocumentStorage;
use App\Support\SpreadsheetCell;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

beforeEach(fn () => seedConfiguration());

it('agrega las cabeceras de seguridad a las páginas y al API', function () {
    $page = get('/login');
    $api = postJson('/api/operaciones/service-request/ai-response/X', []);

    foreach ([$page, $api] as $response) {
        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        expect($response->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'");
    }

    expect(get('http://localhost/login')->headers->has('Strict-Transport-Security'))->toBeFalse();
});

it('envía HSTS solo por HTTPS', function () {
    get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

it('los límites de intentos salen de la configuración', function () {
    config(['security.rate_limits.ai_webhook' => 2, 'services.alena_diligence.token' => 'token-de-prueba']);

    postJson('/api/operaciones/service-request/ai-response/X', [], ['X-Webhook-Token' => 'otro'])->assertUnauthorized();
    postJson('/api/operaciones/service-request/ai-response/X', [], ['X-Webhook-Token' => 'otro'])->assertUnauthorized();
    postJson('/api/operaciones/service-request/ai-response/X', [], ['X-Webhook-Token' => 'otro'])->assertTooManyRequests();
});

it('ningún texto del cliente llega a Excel como fórmula', function () {
    expect(SpreadsheetCell::safe('=HYPERLINK("http://x","clic")'))->toBe('\'=HYPERLINK("http://x","clic")')
        ->and(SpreadsheetCell::safe('+57 300'))->toBe("'+57 300")
        ->and(SpreadsheetCell::safe('Ana'))->toBe('Ana')
        ->and(SpreadsheetCell::safe(12))->toBe(12);

    $request = ServiceRequest::factory()->for(userWithRole('Standard'))->status(ServiceRequestStatus::Pending)
        ->create(['name_of_the_evaluated' => '=cmd|\' /C calc\'!A0', 'customer_comment' => '@SUM(1+1)']);
    $row = (new ServiceRequestsReport(ServiceRequest::query(), false))->map($request->load(['user.company', 'documents']));

    expect($row)->toContain("'=cmd|' /C calc'!A0")->toContain("'@SUM(1+1)");
});

it('los documentos se descargan sin que el navegador adivine el tipo y solo redirigen a http o https', function () {
    Storage::fake('local');
    Storage::disk('local')->put('a.pdf', '%PDF-1.4');
    $request = ServiceRequest::factory()->create();
    $file = ServiceRequestDocument::query()->create(['service_request_id' => $request->id, 'kind' => 'rut_file', 'disk' => 'local', 'path' => 'a.pdf']);
    $link = ServiceRequestDocument::query()->create(['service_request_id' => $request->id, 'kind' => 'rut_file', 'disk' => DocumentStorage::URL_DISK, 'path' => 'javascript:alert(1)']);

    $storage = app(DocumentStorage::class);

    expect($storage->download($file)->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and(fn () => $storage->download($link))->toThrow(NotFoundHttpException::class);
});

it('las contraseñas nuevas cumplen la política configurada', function () {
    $rules = ['password' => ['required', Password::defaults()]];

    expect(Validator::make(['password' => 'corta1'], $rules)->fails())->toBeTrue()
        ->and(Validator::make(['password' => 'solamenteletras'], $rules)->fails())->toBeTrue()
        ->and(Validator::make(['password' => 'clave-segura-2026'], $rules)->fails())->toBeTrue()
        ->and(Validator::make(['password' => 'Clave-Segura-2026'], $rules)->passes())->toBeTrue();
});

it('un webhook de IA con token inválido se rechaza y queda registrado con la IP', function () {
    config(['services.alena_diligence.token' => 'secreto-correcto']);
    $log = Log::spy();

    postJson('/api/operaciones/service-request/ai-response/ABC', [], ['X-Webhook-Token' => 'otro'])->assertUnauthorized();

    $log->shouldHaveReceived('warning')->withArgs(fn (string $message, array $context) => str_contains($message, 'token inválido') && array_key_exists('ip', $context))->once();
});
