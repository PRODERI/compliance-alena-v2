<x-filament-widgets::widget>
    <x-filament::section heading="Resumen por cliente">
        @if (empty($rows))
            <p style="color: var(--gray-500);">No hay solicitudes con estos filtros.</p>
        @else
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: .875rem;">
                    <thead>
                        <tr style="text-align: left; border-bottom: 1px solid var(--gray-200);">
                            <th style="padding: .5rem;">Cliente</th>
                            <th style="padding: .5rem; text-align: right;">Total</th>
                            <th style="padding: .5rem; text-align: right;">Realizadas</th>
                            @foreach ($results as $label)
                                <th style="padding: .5rem; text-align: right;">{{ $label }}</th>
                            @endforeach
                            <th style="padding: .5rem; text-align: right;">% favorable</th>
                            <th style="padding: .5rem; text-align: right;">PEP</th>
                            <th style="padding: .5rem; text-align: right;">Canceladas o rechazadas</th>
                            <th style="padding: .5rem; text-align: right;">Días promedio</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr style="border-bottom: 1px solid var(--gray-100);">
                                <td style="padding: .5rem;">{{ $row['client'] }}</td>
                                <td style="padding: .5rem; text-align: right;">{{ $row['total'] }}</td>
                                <td style="padding: .5rem; text-align: right;">{{ $row['done'] }}</td>
                                @foreach ($results as $value => $label)
                                    <td style="padding: .5rem; text-align: right;">{{ $row['results'][$value] ?? 0 }}</td>
                                @endforeach
                                <td style="padding: .5rem; text-align: right;">{{ number_format($row['favorable_pct'], 1, ',', '.') }} %</td>
                                <td style="padding: .5rem; text-align: right;">{{ $row['pep'] }}</td>
                                <td style="padding: .5rem; text-align: right;">{{ $row['cancelled'] }}</td>
                                <td style="padding: .5rem; text-align: right;">{{ number_format($row['average_days'], 1, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
