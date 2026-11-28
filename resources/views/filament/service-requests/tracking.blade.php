@php
    use App\Enums\ServiceRequestStatus as Status;
    use Filament\Support\Icons\Heroicon;

    /** @var \App\Models\ServiceRequest $request */
    $timezone = config('compliance.display_timezone');
    $status = $request->status;
    $stopped = in_array($status, [Status::Rejected, Status::Cancelled, Status::CancelledByClient], true);

    // Paso alcanzado: 1 recibida, 2 en análisis, 3 lista. Una solicitud detenida marca el último paso en rojo.
    $reached = match ($status) {
        Status::Pending => 1,
        Status::InProcess, Status::Intensified => 2,
        default => 3,
    };
    $steps = [
        ['label' => __('ui.tracking.steps.received'), 'icon' => Heroicon::OutlinedInboxArrowDown],
        ['label' => $status === Status::Intensified ? __('ui.tracking.steps.intensified') : __('ui.tracking.steps.analysis'), 'icon' => Heroicon::OutlinedMagnifyingGlass],
        ['label' => $stopped ? $status->getLabel() : __('ui.tracking.steps.done'), 'icon' => $stopped ? Heroicon::OutlinedXCircle : Heroicon::OutlinedCheckBadge],
    ];
    $icons = [
        'created' => Heroicon::OutlinedPlusCircle,
        'assigned' => Heroicon::OutlinedUserCircle,
        'status' => Heroicon::OutlinedArrowPath,
        'intensified' => Heroicon::OutlinedMagnifyingGlassPlus,
        'client' => Heroicon::OutlinedArrowUpTray,
        'concept' => Heroicon::OutlinedDocumentCheck,
        'result' => Heroicon::OutlinedCheckCircle,
        'documents' => Heroicon::OutlinedPaperClip,
        'closed' => Heroicon::OutlinedXCircle,
        'reminder' => Heroicon::OutlinedBellAlert,
        'ai' => Heroicon::OutlinedCpuChip,
    ];
@endphp

<div class="alena-report">
    <ol class="alena-track-steps">
        @foreach ($steps as $i => $step)
            @php
                $number = $i + 1;
                $state = $number < $reached || ($number === $reached && $number === 3 && ! $stopped) ? 'done'
                    : ($number === $reached ? ($stopped ? 'stopped' : 'current') : 'pending');
            @endphp
            <li class="alena-track-step alena-track-{{ $state }}">
                <span class="alena-track-step-icon"><x-filament::icon :icon="$step['icon']" /></span>
                <span class="alena-track-step-label">{{ $step['label'] }}</span>
                @if ($state === 'current')
                    <span class="alena-track-step-now">{{ __('ui.tracking.now') }}</span>
                @endif
            </li>
        @endforeach
    </ol>

    <p class="alena-report-help">{{ __('ui.tracking.status_help.'.($stopped ? 'stopped' : $reached)) }}</p>

    <section class="alena-report-block">
        <h3 class="alena-report-title">{{ __('ui.tracking.history') }}</h3>

        @if ($events === [])
            <p class="alena-report-empty">{{ __('ui.tracking.empty') }}</p>
        @else
            <ol class="alena-track-timeline">
                @foreach (array_reverse($events) as $event)
                    <li class="alena-track-event">
                        <span class="alena-track-event-icon alena-track-kind-{{ $event['kind'] }}">
                            <x-filament::icon :icon="$icons[$event['kind']] ?? Heroicon::OutlinedClock" />
                        </span>
                        <div class="alena-track-event-body">
                            <p class="alena-track-event-title">{{ $event['title'] }}</p>
                            @if ($event['detail'])
                                <p class="alena-track-event-detail">{{ $event['detail'] }}</p>
                            @endif
                            <p class="alena-track-event-meta">
                                {{ $event['approximate'] ? __('ui.tracking.approx').' ' : '' }}{{ $event['date']->timezone($timezone)->format('d/m/Y h:i A') }}
                                @if ($event['user'])
                                    · {{ $event['user'] }}
                                @endif
                            </p>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>
</div>
