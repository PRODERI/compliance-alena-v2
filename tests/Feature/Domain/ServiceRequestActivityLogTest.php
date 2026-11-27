<?php

use App\Enums\ServiceRequestResult;
use App\Enums\ServiceRequestStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\actingAs;

/* Función de historial de v1: el ciclo de vida de cada solicitud queda en el log "solicitudes". */

/** @return Collection<int, Activity> */
function requestLog(ServiceRequest $request): Collection
{
    return Activity::query()->inLog(ServiceRequest::ACTIVITY_LOG)->forSubject($request)->with('causer')->oldest('id')->get();
}

it('registra la creación y los cambios de estado con quién los hizo', function () {
    $operator = User::factory()->create();
    $request = ServiceRequest::factory()->create();

    actingAs($operator);
    $request->update(['status' => ServiceRequestStatus::InProcess, 'user_operador_id' => $operator->id]);
    $request->update(['status' => ServiceRequestStatus::Done, 'result' => ServiceRequestResult::Favorable]);

    $log = requestLog($request);

    expect($log->pluck('event')->all())->toBe(['created', 'updated', 'updated'])
        ->and($log[1]->causer->is($operator))->toBeTrue()
        ->and($log[2]->attribute_changes['attributes'])->toMatchArray(['status' => 'Realizado', 'result' => 'Favorable'])
        ->and($log[2]->attribute_changes['old'])->toMatchArray(['status' => 'En proceso']);
});

it('no registra datos personales del evaluado ni cambios fuera del ciclo de vida', function () {
    $request = ServiceRequest::factory()->create();

    $request->update(['name_of_the_evaluated' => 'Otro nombre', 'phone_1' => '3000000000']);

    $created = requestLog($request)->sole();

    expect(array_keys($created->attribute_changes['attributes']))
        ->not->toContain('name_of_the_evaluated', 'identification_number', 'phone_1');
});
