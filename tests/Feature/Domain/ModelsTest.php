<?php

use App\Enums\ServiceRequestStatus;
use App\Models\Company;
use App\Models\MeetingAssistant;
use App\Models\MeetingDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\seed;

it('migra y siembra desde cero', function () {
    seed(DatabaseSeeder::class);

    expect(DB::table('counterparty_types')->count())->toBe(16)
        ->and(DB::table('roles')->count())->toBe(9)
        ->and(DB::table('catalog_items')->count())->toBe(44);
});

it('toma el resultado por defecto del catálogo', function () {
    seed(CatalogSeeder::class);

    expect(ServiceRequest::factory()->create()->result)->toBe('Sin Definir');
});

it('guarda los valores con los strings de v1', function () {
    $request = ServiceRequest::factory()->create([
        'type_service' => 'Debida Diligencia Intensificada',
        'status' => ServiceRequestStatus::CancelledByClient,
        'result' => 'Para revisión',
    ]);

    $row = DB::table('service_requests')->where('id', $request->id)->sole(['type_service', 'status', 'result']);

    expect((array) $row)->toBe([
        'type_service' => 'Debida Diligencia Intensificada',
        'status' => 'Cancelada por el cliente',
        'result' => 'Para revisión',
    ]);
});

it('relaciona solicitudes con usuario, empresa, operador, documentos y miembros', function () {
    $operator = User::factory()->create();
    $request = ServiceRequest::factory()->create(['user_operador_id' => $operator->id]);
    $request->documents()->create(['kind' => 'rut_file', 'disk' => 's3', 'path' => 'formats/rut.pdf']);
    $request->members()->create(['name' => 'Miembro', 'role' => 'accionista ']);

    $request->refresh();

    expect($request->operator->is($operator))->toBeTrue()
        ->and($request->user->company)->toBeInstanceOf(Company::class)
        ->and($request->documents->first()->kind)->toBe('rut_file')
        ->and($request->members->first()->role)->toBe('accionista ');
});

it('relaciona actas, asistentes y firmas', function () {
    $acta = MeetingDocument::factory()->create();
    $assistant = MeetingAssistant::factory()->create();
    $acta->assistants()->attach($assistant, ['type' => 'Organizador']);

    $signature = $acta->signatures()->first();

    expect($acta->assistants->first()->signature->type)->toBe('Organizador')
        ->and($signature->approved)->toBeNull()
        ->and($signature->assistant->is($assistant))->toBeTrue();
});

it('las solicitudes y las actas se borran de forma lógica', function () {
    $request = ServiceRequest::factory()->create();
    $acta = MeetingDocument::factory()->create();

    $request->delete();
    $acta->delete();

    expect(ServiceRequest::withTrashed()->find($request->id))->not->toBeNull()
        ->and(MeetingDocument::withTrashed()->find($acta->id))->not->toBeNull();
});

it('no deja borrar una empresa con usuarios', function () {
    $user = User::factory()->create();

    expect(fn () => $user->company->delete())->toThrow(QueryException::class);
});

it('activitylog:clean está bloqueado', function () {
    expect(Artisan::call('activitylog:clean', ['--force' => true]))->toBe(1);
});
