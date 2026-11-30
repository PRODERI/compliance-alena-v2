<?php

namespace App\Services\ServiceRequests;

use App\Enums\AiResponseStatus;
use App\Enums\ServiceRequestStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * Datos de la auditoría de operadores. La tabla de solicitudes no guarda cuándo se tomó ni cuántas veces se rechazó
 * o se devolvió al inicio: se lee del historial (activity_log), que registra cada cambio con su fecha y su autor.
 *
 * - Tomada: la última vez que se le asignó operador (si se devolvió al inicio y se volvió a tomar, cuenta la nueva).
 * - Espera: de la solicitud a la toma. Respuesta: de la toma al cierre con resultado. Días calendario.
 * - Devuelta al inicio: pasó a Pendiente y perdió el operador; se le cuenta a quien la devolvió.
 */
class OperatorPerformance
{
    /**
     * Solicitudes que algún operador ha tomado, con el alcance del usuario y los datos del historial.
     *
     * @return Builder<ServiceRequest>
     */
    public function query(User $viewer): Builder
    {
        $query = ServiceRequest::query()
            ->with(['user.company', 'operator'])
            ->where(fn (Builder $q) => $q->whereNotNull('user_operador_id')->orWhereExists($this->assignments()))
            ->addSelect([
                'taken_at' => $this->assignments()->select('activity_log.created_at')->latest('activity_log.id')->limit(1),
                'rejections_count' => $this->rejections()->selectRaw('count(*)'),
                'resets_count' => $this->resets()->selectRaw('count(*)'),
            ])
            ->withCasts(['taken_at' => 'datetime', 'rejections_count' => 'integer', 'resets_count' => 'integer']);

        return ServiceRequest::constrainToVisible($query, $viewer);
    }

    /**
     * Filtros de la pantalla (los comparten Rendimiento, Solicitudes y el Excel): user_operador_id, company_id,
     * type_service, status (lista), result, person_type, counterparty, is_pep ('1'/'0'), origin ('ai'/'operator'),
     * situation ('overdue'/'rejected'/'reset'), date_field ('created'/'closed'), from, until (Y-m-d).
     *
     * @param  Builder<ServiceRequest>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<ServiceRequest>
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        $value = fn (string $key): mixed => filled($filters[$key] ?? null) ? $filters[$key] : null;
        $dateColumn = ($value('date_field') ?? 'created') === 'closed' ? 'date_end_service' : 'created_at';

        return $query
            ->when($value('user_operador_id'), fn (Builder $q, string $id) => $q->where('user_operador_id', $id))
            ->when($value('company_id'), fn (Builder $q, string $id) => $q->whereHas('user', fn (Builder $u) => $u->where('company_id', $id)))
            ->when($value('type_service'), fn (Builder $q, string $type) => $q->where('type_service', $type))
            ->when($value('status'), fn (Builder $q, array $statuses) => $q->whereIn('status', $statuses))
            ->when($value('result'), fn (Builder $q, string $result) => $q->where('result', $result))
            ->when($value('person_type'), fn (Builder $q, string $type) => $q->where('person_type', $type))
            ->when($value('counterparty'), fn (Builder $q, string $counterparty) => $q->where('counterparty', $counterparty))
            ->when($value('is_pep') !== null, fn (Builder $q) => $q->where('is_pep', (bool) $value('is_pep')))
            ->when($value('origin'), fn (Builder $q, string $origin) => $q->where('status', ServiceRequestStatus::Done)
                ->where(fn (Builder $w) => $origin === 'ai'
                    ? $w->where('ai_response_status', AiResponseStatus::Approved)
                    : $w->whereNull('ai_response_status')->orWhere('ai_response_status', '!=', AiResponseStatus::Approved)))
            ->when($value('situation'), fn (Builder $q, string $situation) => match ($situation) {
                'overdue' => $q->whereIn('status', [ServiceRequestStatus::InProcess, ServiceRequestStatus::Intensified])
                    ->whereExists($this->assignments()->where('activity_log.created_at', '<', $this->overdueSince()))
                    ->whereNotExists($this->assignments()->where('activity_log.created_at', '>=', $this->overdueSince())),
                'rejected' => $q->whereExists($this->rejections()),
                'reset' => $q->whereExists($this->resets()),
                default => $q,
            })
            ->when($value('from'), fn (Builder $q, string $date) => $q->where($dateColumn, '>=', $this->dayStart($date)))
            ->when($value('until'), fn (Builder $q, string $date) => $q->where($dateColumn, '<', $this->dayStart($date)->addDay()));
    }

    /** Una solicitud en curso tomada antes de este momento está atrasada. */
    private function overdueSince(): CarbonInterface
    {
        return now()->subDays((int) config('compliance.audit.overdue_days'));
    }

    /** Inicio del día en la zona horaria de visualización, en UTC (como se guardan las fechas). */
    private function dayStart(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, (string) config('compliance.display_timezone'))->startOfDay()->utc();
    }

    /**
     * Periodos rápidos: fechas desde/hasta (Y-m-d, zona horaria de visualización).
     *
     * @return array{0: string, 1: string}|null
     */
    public static function period(?string $period): ?array
    {
        $today = now()->timezone((string) config('compliance.display_timezone'))->startOfDay();

        $range = match ($period) {
            'this_month' => [$today->copy()->startOfMonth(), $today],
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
            'last_30' => [$today->copy()->subDays(29), $today],
            'last_90' => [$today->copy()->subDays(89), $today],
            'this_year' => [$today->copy()->startOfYear(), $today],
            default => null,
        };

        return $range === null ? null : [$range[0]->toDateString(), $range[1]->toDateString()];
    }

    public function takenAt(ServiceRequest $request): ?CarbonInterface
    {
        $value = $request->getAttribute('taken_at');

        return $value instanceof CarbonInterface ? $value : null;
    }

    /** Días desde que se pidió hasta que la tomó el operador. */
    public function waitDays(ServiceRequest $request): ?float
    {
        $taken = $this->takenAt($request);

        return $taken && $request->created_at ? $this->days($request->created_at, $taken) : null;
    }

    /** Días desde que la tomó hasta que la cerró con resultado. */
    public function responseDays(ServiceRequest $request): ?float
    {
        $taken = $this->takenAt($request);

        return $taken && $request->status === ServiceRequestStatus::Done && $request->date_end_service
            ? $this->days($taken, $request->date_end_service)
            : null;
    }

    /** "5 h" si es menos de un día; "2,5 días" si no. */
    public static function formatDays(?float $days): ?string
    {
        if ($days === null) {
            return null;
        }

        return $days < 1
            ? max(0, (int) round($days * 24)).' h'
            : number_format($days, 1, ',', '.').' días';
    }

    /**
     * Indicadores por operador de las solicitudes dadas (salidas de query(), ya filtradas).
     *
     * @param  Builder<ServiceRequest>  $filtered
     * @return list<array{operator: string, assigned: int, done: int, open: int, overdue: int, rejected: int, rejected_pct: float, cancelled: int, cancelled_pct: float, intensified: int, resets: int, ai_closed: int, avg_wait_days: ?float, avg_response_days: ?float}>
     */
    public function byOperator(Builder $filtered): array
    {
        $rows = $filtered->clone()->reorder()->get();
        $resets = $this->resetsByCauser($rows->modelKeys());
        $overdueSince = $this->overdueSince();

        $operatorIds = $rows->pluck('user_operador_id')->filter()->merge(array_keys($resets))->unique()->values();
        $names = User::query()->whereIn('id', $operatorIds)->get()->mapWithKeys(fn (User $user) => [$user->id => $user->fullName()]);

        return $operatorIds->map(function (string $operatorId) use ($rows, $resets, $names, $overdueSince) {
            $mine = $rows->where('user_operador_id', $operatorId);
            $open = $mine->whereIn('status', [ServiceRequestStatus::InProcess, ServiceRequestStatus::Intensified]);
            $rejected = $mine->filter(fn (ServiceRequest $row) => (int) $row->getAttribute('rejections_count') > 0)->count();
            $cancelled = $mine->where('status', ServiceRequestStatus::Cancelled)->count();

            return [
                'operator' => $names[$operatorId] ?? '—',
                'assigned' => $mine->count(),
                'done' => $mine->where('status', ServiceRequestStatus::Done)->count(),
                'open' => $open->count(),
                'overdue' => $open->filter(fn (ServiceRequest $row) => $this->takenAt($row)?->lessThan($overdueSince) ?? false)->count(),
                'rejected' => $rejected,
                'rejected_pct' => $this->percent($rejected, $mine->count()),
                'cancelled' => $cancelled,
                'cancelled_pct' => $this->percent($cancelled, $mine->count()),
                'intensified' => $mine->filter(fn (ServiceRequest $row) => $row->intensified_at !== null)->count(),
                'resets' => $resets[$operatorId] ?? 0,
                'ai_closed' => $mine->where('status', ServiceRequestStatus::Done)->where('ai_response_status', AiResponseStatus::Approved)->count(),
                'avg_wait_days' => $this->average($mine->map(fn (ServiceRequest $row) => $this->waitDays($row))),
                'avg_response_days' => $this->average($mine->map(fn (ServiceRequest $row) => $this->responseDays($row))),
            ];
        })->sortByDesc('assigned')->values()->all();
    }

    /**
     * @param  list<int|string>  $requestIds
     * @return array<string, int>
     */
    private function resetsByCauser(array $requestIds): array
    {
        return collect($requestIds)->chunk(500)->flatMap(fn (Collection $ids) => $this->activities()
            ->where('attribute_changes->attributes->status', ServiceRequestStatus::Pending->value)
            ->whereNotNull('attribute_changes->old->user_operador_id')
            ->whereNotNull('causer_id')
            ->whereIn('subject_id', $ids->all())
            ->pluck('causer_id'))
            ->countBy()->all();
    }

    /** @return Builder<Activity> */
    private function activities(): Builder
    {
        return Activity::query()
            ->where('log_name', ServiceRequest::ACTIVITY_LOG)
            ->where('subject_type', (new ServiceRequest)->getMorphClass());
    }

    /** @return Builder<Activity> */
    private function ofRequest(): Builder
    {
        return $this->activities()->whereColumn('activity_log.subject_id', 'service_requests.id');
    }

    /** @return Builder<Activity> */
    private function assignments(): Builder
    {
        return $this->ofRequest()->whereNotNull('attribute_changes->attributes->user_operador_id');
    }

    /** @return Builder<Activity> */
    private function rejections(): Builder
    {
        return $this->ofRequest()->where('attribute_changes->attributes->status', ServiceRequestStatus::Rejected->value);
    }

    /** @return Builder<Activity> */
    private function resets(): Builder
    {
        return $this->ofRequest()
            ->where('attribute_changes->attributes->status', ServiceRequestStatus::Pending->value)
            ->whereNotNull('attribute_changes->old->user_operador_id');
    }

    private function days(CarbonInterface $from, CarbonInterface $to): float
    {
        return round(max(0, $from->diffInMinutes($to)) / 1440, 1);
    }

    /** @param  Collection<int, float|null>  $values */
    private function average(Collection $values): ?float
    {
        $values = $values->filter(fn (?float $value) => $value !== null);

        return $values->isEmpty() ? null : round((float) $values->avg(), 1);
    }

    private function percent(int $part, int $whole): float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : 0.0;
    }
}
