<?php

namespace App\Services\ServiceRequests;

use App\Enums\Catalog;
use App\Enums\ServiceRequestStatus;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Cifras de las solicitudes que el usuario puede ver (v1: Statistics\DueDiligences y GeneralStatistics,
 * que eran casi iguales; aquí son una sola con filtro por tipo de servicio). Respeta el mismo alcance
 * que el resto de la aplicación (ServiceRequest::visibleTo).
 */
class RequestStatistics
{
    /**
     * Filtros: type_service, status, result, company_id, from, until (fechas Y-m-d).
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<ServiceRequest>
     */
    public function query(User $user, array $filters = []): Builder
    {
        return ServiceRequest::query()->visibleTo($user)
            ->when($filters['type_service'] ?? null, fn (Builder $q, string $value) => $q->where('type_service', $value))
            ->when($filters['status'] ?? null, fn (Builder $q, string $value) => $q->where('status', $value))
            ->when($filters['result'] ?? null, fn (Builder $q, string $value) => $q->where('result', $value))
            ->when($filters['company_id'] ?? null, fn (Builder $q, string $value) => $q->whereHas('user', fn (Builder $u) => $u->where('company_id', $value)))
            ->when($filters['from'] ?? null, fn (Builder $q, string $date) => $q->where('created_at', '>=', $this->dayStart($date)))
            ->when($filters['until'] ?? null, fn (Builder $q, string $date) => $q->where('created_at', '<=', $this->dayStart($date)->addDay()->subSecond()));
    }

    /**
     * Filas mínimas para calcular todo en memoria (unas miles de solicitudes; sin funciones de fecha
     * propias de cada motor de base de datos).
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, ServiceRequest>
     */
    public function rows(User $user, array $filters = []): Collection
    {
        return $this->query($user, $filters)
            ->with(['user:id,company_id,name,lastname', 'user.company:id,name', 'operator:id,name,lastname'])
            ->get(['id', 'user_id', 'user_operador_id', 'status', 'result', 'is_pep', 'person_type', 'type_service', 'created_at', 'date_end_service']);
    }

    /**
     * @param  Collection<int, ServiceRequest>  $rows
     * @return array{total: int, active: int, done: int, done_pct: float, favorable_pct: float, pep_pct: float, closed_negative: int, average_days: float}
     */
    public function kpis(Collection $rows): array
    {
        $done = $rows->where('status', ServiceRequestStatus::Done);
        $favorable = $this->favorableValues();

        return [
            'total' => $rows->count(),
            'active' => $rows->whereIn('status', [ServiceRequestStatus::Pending, ServiceRequestStatus::InProcess, ServiceRequestStatus::Intensified])->count(),
            'done' => $done->count(),
            'done_pct' => $this->percent($done->count(), $rows->count()),
            'favorable_pct' => $this->percent($done->whereIn('result', $favorable)->count(), $done->count()),
            'pep_pct' => $this->percent($done->where('is_pep', true)->count(), $done->count()),
            'closed_negative' => $rows->whereIn('status', [ServiceRequestStatus::Cancelled, ServiceRequestStatus::CancelledByClient, ServiceRequestStatus::Rejected])->count(),
            'average_days' => $this->averageDays($done),
        ];
    }

    /**
     * Solicitudes por mes (zona horaria de visualización).
     *
     * @param  Collection<int, ServiceRequest>  $rows
     * @return array<string, int>
     */
    public function byMonth(Collection $rows): array
    {
        $timezone = (string) config('compliance.display_timezone');

        return $rows->sortBy('created_at')
            ->groupBy(fn (ServiceRequest $row) => $row->created_at?->timezone($timezone)->format('Y-m') ?? '—')
            ->map->count()->all();
    }

    /**
     * Conteo por un campo, con la etiqueta del catálogo o del enum.
     *
     * @param  Collection<int, ServiceRequest>  $rows
     * @return array<string, int>
     */
    public function countBy(Collection $rows, string $field): array
    {
        return $rows->groupBy(fn (ServiceRequest $row) => $this->label($row, $field))
            ->map->count()->sortDesc()->all();
    }

    /**
     * Realizadas por operador.
     *
     * @param  Collection<int, ServiceRequest>  $rows
     * @return array<string, int>
     */
    public function doneByOperator(Collection $rows): array
    {
        return $rows->where('status', ServiceRequestStatus::Done)
            ->groupBy(fn (ServiceRequest $row) => $row->operator?->fullName() ?? 'Sin asignar')
            ->map->count()->sortDesc()->all();
    }

    /**
     * Resumen por cliente (v1: "tabla resumen por Cliente").
     *
     * Una columna por cada resultado activo del catálogo (sin escribir los resultados en el código).
     *
     * @param  Collection<int, ServiceRequest>  $rows
     * @return list<array{client: string, total: int, done: int, results: array<string, int>, favorable_pct: float, pep: int, cancelled: int, average_days: float}>
     */
    public function byClient(Collection $rows): array
    {
        $favorable = $this->favorableValues();
        $results = CatalogItem::options(Catalog::Results);

        return $rows->groupBy(fn (ServiceRequest $row) => $row->user->company->name ?? 'Sin cliente')
            ->map(function (Collection $items, string $client) use ($favorable, $results) {
                $done = $items->where('status', ServiceRequestStatus::Done);

                return [
                    'client' => $client,
                    'total' => $items->count(),
                    'done' => $done->count(),
                    'results' => collect($results)->map(fn (string $label, string $value) => $done->where('result', $value)->count())->all(),
                    'favorable_pct' => $this->percent($done->whereIn('result', $favorable)->count(), $done->count()),
                    'pep' => $done->where('is_pep', true)->count(),
                    'cancelled' => $items->whereIn('status', [ServiceRequestStatus::Cancelled, ServiceRequestStatus::CancelledByClient, ServiceRequestStatus::Rejected])->count(),
                    'average_days' => $this->averageDays($done),
                ];
            })
            ->sortByDesc('total')->values()->all();
    }

    /**
     * Resultados que cuentan como favorables para el porcentaje: los que en el catálogo tienen el texto
     * de concepto "limpio" (settings.favorable), con Favorable como valor por defecto.
     *
     * @return list<string>
     */
    private function favorableValues(): array
    {
        $configured = CatalogItem::active(Catalog::Results)->filter(fn (CatalogItem $item) => $item->setting('favorable') === true)->pluck('value')->all();

        return $configured === [] ? ['Favorable'] : array_values($configured);
    }

    /** @param  Collection<int, ServiceRequest>  $done */
    private function averageDays(Collection $done): float
    {
        $days = $done->filter(fn (ServiceRequest $row) => $row->date_end_service && $row->created_at)
            ->map(fn (ServiceRequest $row) => $row->created_at->diffInDays($row->date_end_service));

        return round((float) ($days->avg() ?? 0), 1);
    }

    private function label(ServiceRequest $row, string $field): string
    {
        return match ($field) {
            'status' => $row->status->getLabel(),
            'result' => CatalogItem::labelFor(Catalog::Results, $row->result) ?? 'Sin definir',
            'person_type' => CatalogItem::labelFor(Catalog::PersonTypes, $row->person_type) ?? 'Sin definir',
            'type_service' => CatalogItem::labelFor(Catalog::ServiceTypes, $row->type_service) ?? '—',
            default => (string) $row->getAttribute($field),
        };
    }

    private function percent(int $part, int $whole): float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : 0.0;
    }

    private function dayStart(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, (string) config('compliance.display_timezone'))->startOfDay()->utc();
    }
}
