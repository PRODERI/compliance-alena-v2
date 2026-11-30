<?php

use App\Actions\ServiceRequests\CloseWithResult;
use App\Actions\ServiceRequests\RejectRequest;
use App\Actions\ServiceRequests\ResetRequest;
use App\Actions\ServiceRequests\SaveInternalNotes;
use App\Actions\ServiceRequests\TakeRequest;
use App\Enums\AiResponseStatus;
use App\Enums\ServiceRequestStatus;
use App\Exports\OperatorAuditReport;
use App\Filament\Pages\OperatorAudit;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\ServiceRequests\OperatorPerformance;
use App\Services\ServiceRequests\ServiceRequestTimeline;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\travel;
use function Pest\Laravel\travelTo;
use function Pest\Livewire\livewire;

beforeEach(function () {
    seedConfiguration();
    Mail::fake();
});

/**
 * A toma una el día 1 y la cierra el día 3; toma otra y la rechaza. B toma una y la devuelve al inicio.
 *
 * @return array{a: User, b: User, done: ServiceRequest, rejected: ServiceRequest, reset: ServiceRequest, untouched: ServiceRequest}
 */
function auditScenario(): array
{
    $a = userWithRole('Operador');
    $b = userWithRole('Operador');

    travelTo(now()->startOfDay());
    $done = ServiceRequest::factory()->create();
    $rejected = ServiceRequest::factory()->create();
    $reset = ServiceRequest::factory()->create();
    $untouched = ServiceRequest::factory()->create();

    travel(1)->days();
    actingAs($a);
    app(TakeRequest::class)->handle($a, $done);
    app(TakeRequest::class)->handle($a, $rejected);
    app(RejectRequest::class)->handle($a, $rejected->refresh(), 'Falta el RUT');

    actingAs($b);
    app(TakeRequest::class)->handle($b, $reset);
    app(ResetRequest::class)->handle($b, $reset->refresh());

    travel(2)->days();
    actingAs($a);
    app(CloseWithResult::class)->handle($a, $done->refresh(), ['result' => 'Favorable', 'is_pep' => false, 'report_url' => 'https://vixor.test/informe']);

    return compact('a', 'b', 'done', 'rejected', 'reset', 'untouched');
}

it('solo entra quien tiene el permiso de auditar', function (string $role, bool $allowed) {
    actingAs(userWithRole($role))->get(OperatorAudit::getUrl())->assertStatus($allowed ? 200 : 403);
})->with([
    'Director de cumplimiento' => ['Director de cumplimiento', true],
    'Root' => ['Root', true],
    'Operador' => ['Operador', false],
    'Oficial de Cumplimiento' => ['Oficial de Cumplimiento', false],
    'Standard' => ['Standard', false],
]);

it('calcula tiempos, rechazos y devoluciones de cada solicitud con el historial', function () {
    $s = auditScenario();
    $performance = app(OperatorPerformance::class);
    $rows = $performance->query(userWithRole('Director de cumplimiento'))->get()->keyBy('id');

    expect($rows->keys()->all())->toEqualCanonicalizing([$s['done']->id, $s['rejected']->id, $s['reset']->id])
        ->and($performance->waitDays($rows[$s['done']->id]))->toBe(1.0)
        ->and($performance->responseDays($rows[$s['done']->id]))->toBe(2.0)
        ->and($rows[$s['rejected']->id]->getAttribute('rejections_count'))->toBe(1)
        ->and($rows[$s['reset']->id]->getAttribute('resets_count'))->toBe(1)
        ->and($performance->takenAt($rows[$s['reset']->id]))->not->toBeNull()
        ->and(OperatorPerformance::formatDays(0.25))->toBe('6 h')
        ->and(OperatorPerformance::formatDays(2.5))->toBe('2,5 días');
});

it('arma los indicadores por operador y le cuenta la devolución a quien la hizo', function () {
    $s = auditScenario();
    $performance = app(OperatorPerformance::class);

    $byOperator = collect($performance->byOperator($performance->query(userWithRole('Director de cumplimiento'))))->keyBy('operator');
    $a = $byOperator[$s['a']->fullName()];
    $b = $byOperator[$s['b']->fullName()];

    expect($a)->toMatchArray([
        'assigned' => 2, 'done' => 1, 'open' => 0, 'rejected' => 1, 'rejected_pct' => 50.0,
        'cancelled' => 0, 'resets' => 0, 'avg_wait_days' => 1.0, 'avg_response_days' => 2.0,
    ])->and($b)->toMatchArray(['assigned' => 0, 'resets' => 1]);
});

it('cuenta como atrasadas las que siguen en curso pasados los días configurados', function () {
    config(['compliance.audit.overdue_days' => 2]);
    $operator = userWithRole('Operador');
    $request = ServiceRequest::factory()->create();

    actingAs($operator);
    app(TakeRequest::class)->handle($operator, $request);
    $performance = app(OperatorPerformance::class);
    $director = userWithRole('Director de cumplimiento');

    expect($performance->byOperator($performance->query($director))[0]['overdue'])->toBe(0);

    travel(3)->days();
    expect($performance->byOperator($performance->query($director))[0])->toMatchArray(['open' => 1, 'overdue' => 1]);
});

it('Rendimiento muestra los indicadores y Solicitudes la tabla, sin acciones que cambien nada', function () {
    $s = auditScenario();

    actingAs(userWithRole('Director de cumplimiento'));
    livewire(OperatorAudit::class)
        ->assertSee(['Rendimiento', 'Solicitudes', 'Indicadores por operador', $s['a']->fullName(), $s['b']->fullName()])
        ->assertDontSee($s['done']->name_of_the_evaluated)
        ->set('tab', 'requests')
        ->assertDontSee('Indicadores por operador')
        ->assertCanSeeTableRecords([$s['done'], $s['rejected'], $s['reset']])
        ->assertCanNotSeeTableRecords([$s['untouched']])
        ->assertActionDoesNotExist(TestAction::make('take')->table($s['reset']))
        ->assertActionDoesNotExist(TestAction::make('manage')->table($s['done']))
        ->assertActionVisible(TestAction::make('info')->table($s['done']));
});

it('los filtros de arriba valen para las dos pestañas', function () {
    $s = auditScenario();

    actingAs(userWithRole('Director de cumplimiento'));
    livewire(OperatorAudit::class)
        ->set('filters.user_operador_id', $s['a']->id)
        ->assertSee($s['a']->fullName())
        ->assertDontSee($s['b']->fullName())
        ->set('tab', 'requests')
        ->assertCanSeeTableRecords([$s['done'], $s['rejected']])
        ->assertCanNotSeeTableRecords([$s['reset']])
        ->set('filters.origin', 'operator')
        ->assertCanSeeTableRecords([$s['done']])
        ->assertCanNotSeeTableRecords([$s['rejected']]);
});

it('filtra por situación, por fecha de cierre y con los periodos rápidos', function () {
    $s = auditScenario();
    $performance = app(OperatorPerformance::class);
    $ids = fn (array $filters) => $performance->applyFilters($performance->query(userWithRole('Director de cumplimiento')), $filters)->pluck('id')->all();
    $today = now()->timezone((string) config('compliance.display_timezone'))->toDateString();

    expect($ids(['situation' => 'rejected']))->toBe([$s['rejected']->id])
        ->and($ids(['situation' => 'reset']))->toBe([$s['reset']->id])
        ->and($ids(['date_field' => 'closed', 'from' => $today, 'until' => $today]))->toBe([$s['done']->id])
        ->and($ids(['date_field' => 'closed', 'until' => now()->subDays(10)->toDateString()]))->toBe([])
        ->and(OperatorPerformance::period('last_30'))->toBe([now()->timezone((string) config('compliance.display_timezone'))->subDays(29)->toDateString(), $today])
        ->and(OperatorPerformance::period(null))->toBeNull();
});

it('filtra las atrasadas: en curso y tomadas hace más de los días configurados', function () {
    config(['compliance.audit.overdue_days' => 2]);
    $operator = userWithRole('Operador');
    $old = ServiceRequest::factory()->create();
    $recent = ServiceRequest::factory()->create();

    actingAs($operator);
    app(TakeRequest::class)->handle($operator, $old);
    travel(3)->days();
    app(TakeRequest::class)->handle($operator, $recent);

    $performance = app(OperatorPerformance::class);
    $query = $performance->applyFilters($performance->query(userWithRole('Director de cumplimiento')), ['situation' => 'overdue']);

    expect($query->pluck('id')->all())->toBe([$old->id]);
});

it('el director lee las notas internas y la IA en el historial, pero no puede escribir notas', function () {
    $operator = userWithRole('Operador');
    $request = ServiceRequest::factory()->status(ServiceRequestStatus::Done)->create([
        'user_operador_id' => $operator->id, 'result' => 'Favorable', 'operador_comment' => 'NOTA DEL EQUIPO',
    ]);
    $director = userWithRole('Director de cumplimiento');

    actingAs($director);
    livewire(OperatorAudit::class)
        ->set('tab', 'requests')
        ->mountAction(TestAction::make('info')->table($request))
        ->assertMountedActionModalSee([__('ui.internal_notes.label'), 'NOTA DEL EQUIPO']);

    $request->update(['ai_response_status' => AiResponseStatus::Pending]);
    $titles = array_column(app(ServiceRequestTimeline::class)->for($request, $director, withHistoryOnly: true), 'title');

    expect($titles)->toContain('Llegó la respuesta de la IA')
        ->and(fn () => app(SaveInternalNotes::class)->handle($director, $request, 'cambio'))->toThrow(AuthorizationException::class)
        ->and($request->fresh()?->operador_comment)->toBe('NOTA DEL EQUIPO');
});

it('descarga en Excel las solicitudes filtradas y los indicadores', function () {
    $s = auditScenario();
    Excel::fake();

    actingAs(userWithRole('Director de cumplimiento'));
    livewire(OperatorAudit::class)->callAction('export');

    Excel::assertDownloaded('Auditoria_operadores_'.now()->timezone((string) config('compliance.display_timezone'))->format('d-m-Y-His').'.xlsx', function (OperatorAuditReport $export) use ($s) {
        [$requests, $indicators] = $export->sheets();
        $codes = array_column($requests->array(), 0);

        return $requests->title() === 'Solicitudes'
            && count($codes) === 3 && in_array($s['done']->code, $codes, true)
            && $indicators->title() === 'Indicadores' && count($indicators->array()) === 2;
    });
});
