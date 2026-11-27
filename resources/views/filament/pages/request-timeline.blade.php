@php
    $timezone = config('compliance.display_timezone');
@endphp

@if (empty($events))
    <p style="color: var(--gray-500);">Esta solicitud no tiene eventos registrados.</p>
@else
    <ol style="list-style: none; margin: 0; padding: 0; border-left: 2px solid var(--gray-200); padding-left: 1rem;">
        @foreach ($events as $event)
            <li style="margin-bottom: 1rem;">
                <div style="font-size: .75rem; color: var(--gray-500);">
                    {{ $event['approximate'] ? 'Aprox. ' : '' }}{{ $event['date']->timezone($timezone)->format('d/m/Y h:i A') }}
                    @if ($event['user'])
                        · {{ $event['user'] }}
                    @endif
                    @if ($event['inferred'])
                        · <span title="Tomado de las fechas de la solicitud; no hay registro detallado">según fechas guardadas</span>
                    @endif
                </div>
                <div style="font-weight: 600;">{{ $event['title'] }}</div>
                @if ($event['detail'])
                    <div style="font-size: .875rem; white-space: pre-line;">{{ $event['detail'] }}</div>
                @endif
            </li>
        @endforeach
    </ol>
@endif
