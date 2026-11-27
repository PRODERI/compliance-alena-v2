@php
    $th = 'text-align: left; padding: .5rem .75rem; font-size: .75rem; color: var(--gray-500); border-bottom: 1px solid var(--gray-200);';
    $td = 'padding: .5rem .75rem; border-bottom: 1px solid var(--gray-100); font-size: .875rem;';
    $pct = fn ($value) => $value === null ? '—' : $value.' %';
    $num = fn ($value) => $value === null ? '—' : $value;
    $cards = [
        ['Tickets creados', $indicators['created']],
        ['En atención', $indicators['active']],
        ['Sin asignar', $indicators['unassigned']],
        ['Resueltos', $indicators['resolved']],
        ['Prom. 1ª respuesta', $minutes($indicators['avg_first_response_min'])],
        ['Prom. resolución', $minutes($indicators['avg_resolution_min'])],
        ['SLA 1ª respuesta', $pct($indicators['first_response_sla_pct'])],
        ['SLA resolución', $pct($indicators['resolution_sla_pct'])],
        ['Calificación prom.', $num($indicators['avg_rating'])],
        ['Reaperturas', $indicators['reopened']],
    ];
    $summaries = [
        ['Por agente', $byAgent, 'Asignados', 'assigned'],
        ['Por categoría', $byCategory, 'Creados', 'created'],
    ];
@endphp

<x-filament-panels::page>
    <x-filament::section>
        {{ $this->form }}
        <p style="margin-top: .75rem; font-size: .75rem; color: var(--gray-500);">
            Volumen: tickets creados en el rango. Tiempos, SLA y calificación: tickets resueltos en el rango (horas hábiles).
        </p>
    </x-filament::section>

    <div style="display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(11rem, 1fr));">
        @foreach ($cards as [$label, $value])
            <x-filament::section compact>
                <div style="font-size: .75rem; color: var(--gray-500);">{{ $label }}</div>
                <div style="font-size: 1.5rem; font-weight: 600;">{{ $value }}</div>
            </x-filament::section>
        @endforeach
    </div>

    @foreach ($summaries as [$title, $rows, $extraLabel, $extraKey])
        <x-filament::section :heading="$title">
            @if ($rows->isEmpty())
                <p style="color: var(--gray-500);">Sin datos en el rango.</p>
            @else
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse;">
                        <thead><tr>
                            <th style="{{ $th }}">Nombre</th><th style="{{ $th }}">{{ $extraLabel }}</th><th style="{{ $th }}">Resueltos</th>
                            <th style="{{ $th }}">Prom. 1ª respuesta</th><th style="{{ $th }}">Prom. resolución</th>
                            <th style="{{ $th }}">SLA 1ª resp.</th><th style="{{ $th }}">SLA resolución</th><th style="{{ $th }}">Calificación</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    <td style="{{ $td }}">{{ $row['name'] }}</td><td style="{{ $td }}">{{ $row[$extraKey] ?? '—' }}</td>
                                    <td style="{{ $td }}">{{ $row['resolved'] }}</td>
                                    <td style="{{ $td }}">{{ $minutes($row['avg_first_response_min']) }}</td><td style="{{ $td }}">{{ $minutes($row['avg_resolution_min']) }}</td>
                                    <td style="{{ $td }}">{{ $pct($row['first_response_sla_pct']) }}</td><td style="{{ $td }}">{{ $pct($row['resolution_sla_pct']) }}</td>
                                    <td style="{{ $td }}">{{ $num($row['avg_rating']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @endforeach

    <x-filament::section heading="Por empresa">
        @if ($byCompany->isEmpty())
            <p style="color: var(--gray-500);">Sin datos en el rango.</p>
        @else
            <table style="width: 100%; border-collapse: collapse;">
                <thead><tr><th style="{{ $th }}">Empresa</th><th style="{{ $th }}">Creados</th><th style="{{ $th }}">Resueltos o cerrados</th></tr></thead>
                <tbody>
                    @foreach ($byCompany as $row)
                        <tr><td style="{{ $td }}">{{ $row['name'] }}</td><td style="{{ $td }}">{{ $row['created'] }}</td><td style="{{ $td }}">{{ $row['resolved'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>

    <x-filament::section heading="Control de atención" :description="'Últimos '.$controlLimit.' tickets resueltos en el rango; el Excel incluye todos.'">
        @if ($control->isEmpty())
            <p style="color: var(--gray-500);">Sin tickets resueltos en el rango.</p>
        @else
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead><tr>
                        <th style="{{ $th }}">Ticket</th><th style="{{ $th }}">Agente</th><th style="{{ $th }}">Categoría</th><th style="{{ $th }}">Prioridad</th>
                        <th style="{{ $th }}">1ª respuesta</th><th style="{{ $th }}">Resolución</th><th style="{{ $th }}">SLA 1ª resp.</th>
                        <th style="{{ $th }}">SLA resolución</th><th style="{{ $th }}">Reaperturas</th><th style="{{ $th }}">Calificación</th><th style="{{ $th }}">Resuelto</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($control as $row)
                            <tr>
                                <td style="{{ $td }}">{{ $row['ticket'] }}</td><td style="{{ $td }}">{{ $row['agent'] }}</td>
                                <td style="{{ $td }}">{{ $row['category'] }}</td><td style="{{ $td }}">{{ $row['priority'] }}</td>
                                <td style="{{ $td }}">{{ $minutes($row['first_response_min']) }}</td><td style="{{ $td }}">{{ $minutes($row['resolution_min']) }}</td>
                                <td style="{{ $td }}">{{ $row['first_response_sla'] === null ? '—' : ($row['first_response_sla'] ? 'Sí' : 'No') }}</td>
                                <td style="{{ $td }}">{{ $row['resolution_sla'] === null ? '—' : ($row['resolution_sla'] ? 'Sí' : 'No') }}</td>
                                <td style="{{ $td }}">{{ $row['reopened'] }}</td><td style="{{ $td }}">{{ $num($row['rating']) }}</td>
                                <td style="{{ $td }}">{{ $row['resolved_at'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
