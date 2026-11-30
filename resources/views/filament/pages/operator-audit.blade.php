@php
    use App\Services\ServiceRequests\OperatorPerformance;

    $cell = 'padding: .5rem; text-align: right; white-space: nowrap;';
@endphp

<x-filament-panels::page>
    {{ $this->getFiltersForm() }}

    <x-filament::tabs>
        <x-filament::tabs.item :active="$tab === 'performance'" wire:click="$set('tab', 'performance')" icon="heroicon-o-chart-bar">
            Rendimiento
        </x-filament::tabs.item>
        <x-filament::tabs.item :active="$tab === 'requests'" wire:click="$set('tab', 'requests')" icon="heroicon-o-queue-list">
            Solicitudes
        </x-filament::tabs.item>
    </x-filament::tabs>

    @if ($tab === 'performance')
        @php($rows = $this->indicators())

        <x-filament::section heading="Indicadores por operador" description="Con los filtros de arriba. Los tiempos son días calendario.">
            @if (empty($rows))
                <p style="color: var(--gray-500);">No hay solicitudes con estos filtros.</p>
            @else
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; font-size: .875rem;">
                        <thead>
                            <tr style="text-align: left; border-bottom: 1px solid var(--gray-200);">
                                <th style="padding: .5rem;">Operador</th>
                                <th style="{{ $cell }}">Asignadas</th>
                                <th style="{{ $cell }}">Realizadas</th>
                                <th style="{{ $cell }}">En curso</th>
                                <th style="{{ $cell }}" title="Tomadas hace más de {{ $this->overdueDays() }} días y sin cerrar">Atrasadas (+{{ $this->overdueDays() }} d)</th>
                                <th style="{{ $cell }}">Espera promedio</th>
                                <th style="{{ $cell }}">Respuesta promedio</th>
                                <th style="{{ $cell }}">Rechazadas al cliente</th>
                                <th style="{{ $cell }}">Canceladas</th>
                                <th style="{{ $cell }}">Intensificadas</th>
                                <th style="{{ $cell }}">Devueltas al inicio</th>
                                <th style="{{ $cell }}">Cerradas con IA</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr style="border-bottom: 1px solid var(--gray-100);">
                                    <td style="padding: .5rem;">{{ $row['operator'] }}</td>
                                    <td style="{{ $cell }}">{{ $row['assigned'] }}</td>
                                    <td style="{{ $cell }}">{{ $row['done'] }}</td>
                                    <td style="{{ $cell }}">{{ $row['open'] }}</td>
                                    <td style="{{ $cell }} {{ $row['overdue'] > 0 ? 'color: var(--danger-600); font-weight: 600;' : '' }}">{{ $row['overdue'] }}</td>
                                    <td style="{{ $cell }}">{{ OperatorPerformance::formatDays($row['avg_wait_days']) ?? '—' }}</td>
                                    <td style="{{ $cell }}">{{ OperatorPerformance::formatDays($row['avg_response_days']) ?? '—' }}</td>
                                    <td style="{{ $cell }}">{{ $row['rejected'] }} ({{ number_format($row['rejected_pct'], 1, ',', '.') }} %)</td>
                                    <td style="{{ $cell }}">{{ $row['cancelled'] }} ({{ number_format($row['cancelled_pct'], 1, ',', '.') }} %)</td>
                                    <td style="{{ $cell }}">{{ $row['intensified'] }}</td>
                                    <td style="{{ $cell }}">{{ $row['resets'] }}</td>
                                    <td style="{{ $cell }}">{{ $row['ai_closed'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @else
        {{ $this->table }}
    @endif
</x-filament-panels::page>
