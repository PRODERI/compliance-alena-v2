<?php

namespace App\Exports;

use App\Enums\Catalog;
use App\Exports\Sheets\ArraySheet;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Services\ServiceRequests\OperatorPerformance;
use App\Support\SpreadsheetCell;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Auditoría de operadores en Excel: una hoja con las solicitudes filtradas y otra con los indicadores por operador. */
class OperatorAuditReport implements Export, WithMultipleSheets
{
    /**
     * @param  Builder<ServiceRequest>  $query
     * @param  list<array{operator: string, assigned: int, done: int, open: int, overdue: int, rejected: int, rejected_pct: float, cancelled: int, cancelled_pct: float, intensified: int, resets: int, ai_closed: int, avg_wait_days: ?float, avg_response_days: ?float}>  $indicators
     */
    public function __construct(private Builder $query, private array $indicators) {}

    /** @return list<ArraySheet> */
    public function sheets(): array
    {
        return [
            new ArraySheet('Solicitudes', [
                'Código', 'Operador', 'Cliente', 'Usuario', 'Servicio', 'Evaluado', 'Identificación', 'Estado', 'Resultado',
                '¿Es PEP?', 'Respuesta IA', 'Solicitada', 'Tomada', 'Cerrada', 'Espera (días)', 'Respuesta (días)', 'Rechazos', 'Devoluciones al inicio',
            ], $this->requests()),
            new ArraySheet('Indicadores', [
                'Operador', 'Asignadas', 'Realizadas', 'En curso', 'Atrasadas (+'.config('compliance.audit.overdue_days').' días)',
                'Espera promedio (días)', 'Respuesta promedio (días)', 'Rechazadas al cliente', '% rechazadas', 'Canceladas', '% canceladas',
                'Intensificadas', 'Devueltas al inicio', 'Cerradas con IA',
            ], array_map(fn (array $row) => [
                SpreadsheetCell::safe($row['operator']), $row['assigned'], $row['done'], $row['open'], $row['overdue'],
                $row['avg_wait_days'], $row['avg_response_days'], $row['rejected'], $row['rejected_pct'], $row['cancelled'], $row['cancelled_pct'],
                $row['intensified'], $row['resets'], $row['ai_closed'],
            ], $this->indicators)),
        ];
    }

    /** @return list<list<mixed>> */
    private function requests(): array
    {
        $performance = app(OperatorPerformance::class);

        /** @var list<list<mixed>> */
        return $this->query->clone()->get()->map(fn (ServiceRequest $row) => array_map(SpreadsheetCell::safe(...), [
            $row->code,
            $row->operator?->fullName() ?? '',
            $row->user->company->name ?? '',
            $row->user->fullName(),
            CatalogItem::labelFor(Catalog::ServiceTypes, $row->type_service),
            $row->name_of_the_evaluated,
            $row->identification_number,
            $row->status->getLabel(),
            CatalogItem::labelFor(Catalog::Results, $row->result),
            $row->is_pep ? 'Sí' : 'No',
            $row->ai_response_status?->getLabel() ?? '',
            $this->date($row->created_at),
            $this->date($performance->takenAt($row)),
            $this->date($row->conceptIssuedAt()),
            $performance->waitDays($row),
            $performance->responseDays($row),
            (int) $row->getAttribute('rejections_count'),
            (int) $row->getAttribute('resets_count'),
        ]))->values()->all();
    }

    private function date(?CarbonInterface $date): ?string
    {
        return $date?->timezone((string) config('compliance.display_timezone'))->format('Y-m-d H:i:s');
    }
}
