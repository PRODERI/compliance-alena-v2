<?php

namespace App\Exports\Support;

use App\Models\User;
use App\Services\Support\TicketReportService;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Libro de Excel con la tabla de control y los resúmenes. Todo texto pasa por safeCell() en cada hoja. */
class TicketReportExport implements Export, WithMultipleSheets
{
    /** @param array<string, mixed> $filters */
    public function __construct(private readonly User $actor, private readonly array $filters) {}

    public function sheets(): array
    {
        $svc = app(TicketReportService::class);
        $yn = fn ($v) => $v === null ? '' : ($v ? 'Sí' : 'No');

        $control = $svc->controlTable($this->actor, $this->filters)->map(fn ($r) => [
            $r['ticket'], $r['agent'], $r['category'], $r['priority'], $r['first_response_min'], $r['resolution_min'],
            $yn($r['first_response_sla']), $yn($r['resolution_sla']), $r['reopened'], $r['rating'], $r['resolved_at'],
        ])->all();

        $summary = fn ($rows, string $extraKey) => $rows->map(fn ($r) => [
            $r['name'], $r[$extraKey] ?? '', $r['resolved'], $r['avg_first_response_min'], $r['avg_resolution_min'],
            $r['first_response_sla_pct'], $r['resolution_sla_pct'], $r['avg_rating'],
        ])->all();

        $head = fn (string $second) => ['Nombre', $second, 'Resueltos', 'Prom. 1ª respuesta (min)', 'Prom. resolución (min)', '% SLA 1ª respuesta', '% SLA resolución', 'Calificación prom.'];

        return [
            new TicketReportSheet('Control de atención', ['Ticket', 'Agente', 'Categoría', 'Prioridad', 'Min. 1ª respuesta', 'Min. resolución', 'SLA 1ª resp.', 'SLA resolución', 'Reaperturas', 'Calificación', 'Resuelto'], $control),
            new TicketReportSheet('Por agente', $head('Asignados'), $summary($svc->byAgent($this->actor, $this->filters), 'assigned')),
            new TicketReportSheet('Por categoría', $head('Creados'), $summary($svc->byCategory($this->actor, $this->filters), 'created')),
            new TicketReportSheet('Por empresa', ['Empresa', 'Creados', 'Resueltos o cerrados'],
                $svc->byCompany($this->actor, $this->filters)->map(fn ($r) => [$r['name'], $r['created'], $r['resolved']])->all()),
        ];
    }
}
