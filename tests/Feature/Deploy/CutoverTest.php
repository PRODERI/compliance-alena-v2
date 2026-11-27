<?php

use App\Enums\ServiceRequestStatus;
use App\Models\Company;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestDocument;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(fn () => seedConfiguration());

/** @return array{owner: User, request: ServiceRequest} */
function requestWithReports(): array
{
    $owner = userWithRole('Standard');
    $request = ServiceRequest::factory()->for($owner)->status(ServiceRequestStatus::Done)->create(['code' => 'OSR77', 'result' => 'Favorable']);
    foreach (['r-0.pdf', 'r-1.pdf'] as $position => $path) {
        ServiceRequestDocument::query()->create(['service_request_id' => $request->id, 'kind' => 'result_document', 'position' => $position, 'disk' => 'local', 'path' => $path]);
    }
    ServiceRequestDocument::query()->create(['service_request_id' => $request->id, 'kind' => 'rut_file', 'disk' => 'local', 'path' => 'CONSULTORES/C/rut.pdf']);

    return ['owner' => $owner, 'request' => $request];
}

it('los enlaces de informes de v1 piden sesión y llevan al enlace firmado del informe indicado', function () {
    ['owner' => $owner] = requestWithReports();
    $url = '/operaciones/service-request/documents/'.base64_encode('code=OSR77&informe=1');

    get($url)->assertRedirect('/login');

    actingAs($owner);
    $location = (string) get($url)->assertRedirect()->headers->get('Location');
    expect($location)->toContain('/documentos/')->toContain('signature=');

    $document = ServiceRequestDocument::query()->where('path', 'r-1.pdf')->sole();
    expect($location)->toContain('/documentos/'.$document->id);
});

it('quien no puede ver la solicitud recibe 404, igual que si no existiera', function () {
    requestWithReports();
    actingAs(userWithRole('Standard', Company::factory()->create()));

    get('/operaciones/service-request/documents/'.base64_encode('code=OSR77'))->assertNotFound();
    get('/operaciones/service-request/documents/'.base64_encode('code=NOEXISTE'))->assertNotFound();
    get('/documents/formats/'.base64_encode('CONSULTORES/C/rut.pdf'))->assertNotFound();
});

it('el concepto en PDF y los archivos sueltos de v1 llegan a sus equivalentes con sesión', function () {
    Storage::fake('local');
    Storage::disk('local')->put('CONSULTORES/C/rut.pdf', '%PDF-1.4');
    ['owner' => $owner] = requestWithReports();
    actingAs($owner);

    expect((string) get('/operaciones/service-request/download-concept/'.base64_encode('code=OSR77'))->assertRedirect()->headers->get('Location'))
        ->toContain('/concepto/');
    get('/documents/formats/'.base64_encode('CONSULTORES/C/rut.pdf'))->assertOk()->assertDownload('rut.pdf');
});

it('los enlaces de proveedores ya no existen y todos vencen en la fecha configurada', function () {
    ['owner' => $owner] = requestWithReports();

    get('/operations/service-request/send-comments/'.base64_encode('code=OSR77&respuesta=Terminado&servicio=poligrafia'))->assertStatus(410);

    config(['compliance.legacy_links_until' => now()->subDay()->toDateString()]);
    actingAs($owner);
    get('/operaciones/service-request/documents/'.base64_encode('code=OSR77'))->assertStatus(410);
});

it('los comandos de soporte se pueden apagar mientras v1 los siga corriendo', function () {
    $support = fn () => collect(app(Schedule::class)->events())
        ->filter(fn ($event) => str_contains((string) $event->command, 'support:'))
        ->filter(fn ($event) => $event->filtersPass(app()));

    expect($support())->toHaveCount(5);

    config(['support.scheduler_enabled' => false]);
    expect($support())->toHaveCount(0);
});

it('anonimiza una copia para staging sin tocar códigos, estados ni relaciones', function () {
    ['owner' => $owner, 'request' => $request] = requestWithReports();
    $owner->update(['email' => 'persona.real@cliente.com']);
    DB::table('service_requests')->where('id', $request->id)->update(['name_of_the_evaluated' => 'NOMBRE REAL', 'identification_number' => '79123456']);

    expect(Artisan::call('staging:anonymize', ['--database' => 'otra']))->toBe(1);

    config(['security.staging_password' => 'clave-de-staging-2026']);
    $database = DB::connection()->getDatabaseName();
    expect(Artisan::call('staging:anonymize', ['--database' => $database]))->toBe(0);

    $owner->refresh();
    $request->refresh();

    expect($owner->email)->toEndWith('@example.test')
        ->and(Hash::check('clave-de-staging-2026', (string) DB::table('users')->where('id', $owner->id)->value('password')))->toBeTrue()
        ->and($request->name_of_the_evaluated)->not->toBe('NOMBRE REAL')
        ->and($request->identification_number)->not->toBe('79123456')
        ->and($request->code)->toBe('OSR77')
        ->and($request->status)->toBe(ServiceRequestStatus::Done)
        ->and($request->user_id)->toBe($owner->id)
        ->and(DB::table('service_request_documents')->pluck('path')->every(fn ($path) => str_starts_with($path, 'staging/')))->toBeTrue();
});

it('no anonimiza en producción', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(Artisan::call('staging:anonymize', ['--database' => DB::connection()->getDatabaseName()]))->toBe(1);
});
