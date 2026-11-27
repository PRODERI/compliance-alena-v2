<?php

use App\Enums\ServiceRequestStatus;
use App\Filament\Pages\Statistics;
use App\Filament\Widgets\Statistics\ClientsTableWidget;
use App\Filament\Widgets\Statistics\KpisWidget;
use App\Filament\Widgets\Statistics\MonthlyChart;
use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\ServiceRequests\RequestStatistics;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

beforeEach(fn () => seedConfiguration());

/** Cinco solicitudes de un cliente: 3 realizadas (2 favorables, 1 desfavorable PEP), 1 pendiente, 1 rechazada. */
function statisticsScenario(): User
{
    $client = userWithRole('Admin');
    $operator = userWithRole('Operador');
    $make = fn (array $attributes) => ServiceRequest::factory()->for($client)->create($attributes);

    $make(['status' => ServiceRequestStatus::Done, 'result' => 'Favorable', 'is_pep' => false, 'user_operador_id' => $operator->id, 'created_at' => '2026-10-01 15:00:00', 'date_end_service' => '2026-10-05 15:00:00']);
    $make(['status' => ServiceRequestStatus::Done, 'result' => 'Favorable', 'is_pep' => false, 'user_operador_id' => $operator->id, 'created_at' => '2026-10-10 15:00:00', 'date_end_service' => '2026-10-12 15:00:00']);
    $make(['status' => ServiceRequestStatus::Done, 'result' => 'Desfavorable', 'is_pep' => true, 'user_operador_id' => $operator->id, 'created_at' => '2026-11-01 15:00:00', 'date_end_service' => '2026-11-04 15:00:00', 'person_type' => 'Juridica']);
    $make(['status' => ServiceRequestStatus::Pending, 'created_at' => '2026-11-02 15:00:00']);
    $make(['status' => ServiceRequestStatus::Rejected, 'created_at' => '2026-11-03 15:00:00']);
    ServiceRequest::factory()->create(['status' => ServiceRequestStatus::Done, 'result' => 'Favorable']);

    return $client;
}

it('calcula los indicadores con el alcance del usuario', function () {
    $stats = app(RequestStatistics::class);
    $kpis = $stats->kpis($stats->rows(statisticsScenario()));

    expect($kpis)->toBe([
        'total' => 5,
        'active' => 1,
        'done' => 3,
        'done_pct' => 60.0,
        'favorable_pct' => 66.7,
        'pep_pct' => 33.3,
        'closed_negative' => 1,
        'average_days' => 3.0,
    ]);
});

it('agrupa por mes, resultado, operador y tipo de persona', function () {
    $stats = app(RequestStatistics::class);
    $rows = $stats->rows(statisticsScenario());

    expect($stats->byMonth($rows))->toBe(['2026-10' => 2, '2026-11' => 3])
        ->and($stats->countBy($rows->where('status', ServiceRequestStatus::Done), 'result'))->toBe(['Favorable' => 2, 'Desfavorable' => 1])
        ->and(array_values($stats->doneByOperator($rows)))->toBe([3])
        ->and($stats->countBy($rows, 'person_type'))->toBe(['Natural' => 4, 'Jurídica' => 1]);
});

it('filtra por fechas en la zona horaria de visualización', function () {
    $stats = app(RequestStatistics::class);

    expect($stats->rows(statisticsScenario(), ['from' => '2026-11-01', 'until' => '2026-11-30']))->toHaveCount(3);
});

it('el resumen por cliente tiene una columna por resultado del catálogo', function () {
    CatalogItem::create(['catalog' => 'results', 'value' => 'En estudio', 'label' => 'En estudio', 'sort_order' => 99]);
    $stats = app(RequestStatistics::class);

    $row = $stats->byClient($stats->rows(statisticsScenario()))[0];

    expect($row['results'])->toMatchArray(['Favorable' => 2, 'Desfavorable' => 1, 'En estudio' => 0])
        ->and($row['favorable_pct'])->toBe(66.7)
        ->and($row['cancelled'])->toBe(1);
});

it('el porcentaje favorable usa los resultados marcados en el catálogo', function () {
    CatalogItem::query()->where('catalog', 'results')->where('value', 'Desfavorable')->firstOrFail()
        ->update(['settings' => ['favorable' => true]]);
    $stats = app(RequestStatistics::class);

    expect($stats->kpis($stats->rows(statisticsScenario()))['favorable_pct'])->toBe(100.0);
});

it('la página exige el permiso de estadísticas y muestra sus widgets', function () {
    actingAs(userWithRole('Empleados'))->get('/estadisticas')->assertForbidden();

    $client = statisticsScenario();
    actingAs($client)->get('/estadisticas')->assertOk();

    livewire(KpisWidget::class, ['pageFilters' => []])->assertSee('Solicitudes')->assertSee('66,7 %');
    livewire(MonthlyChart::class, ['pageFilters' => ['type_service' => 'Debida Diligencia']])->assertOk();
    livewire(ClientsTableWidget::class, ['pageFilters' => []])->assertSee($client->company->name);
    livewire(Statistics::class)->assertOk();
});

it('el Oficial puede filtrar por sus clientes asignados', function () {
    $officer = userWithRole('Oficial de Cumplimiento');
    $company = Company::factory()->create();
    $officer->assignedCompanies()->attach($company);
    ServiceRequest::factory()->for(User::factory()->for($company))->count(2)->create();
    ServiceRequest::factory()->create();

    $stats = app(RequestStatistics::class);

    expect($stats->rows($officer))->toHaveCount(2)
        ->and($stats->rows($officer, ['company_id' => $company->id]))->toHaveCount(2);
});
