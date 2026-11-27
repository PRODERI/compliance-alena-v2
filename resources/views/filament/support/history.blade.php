@php
    use Filament\Support\Icons\Heroicon;

    /** @var \App\Models\Support\Ticket $ticket */
    $ticket = $getRecord();
    $conversation = new \App\Services\Support\TicketConversation($ticket, auth()->user());
    $timezone = config('compliance.display_timezone');
    $icons = [
        'created' => Heroicon::OutlinedPlusCircle,
        'assigned' => Heroicon::OutlinedUserCircle,
        'status_changed' => Heroicon::OutlinedArrowPath,
        'priority_changed' => Heroicon::OutlinedFlag,
        'resolved' => Heroicon::OutlinedCheckCircle,
        'closed' => Heroicon::OutlinedLockClosed,
        'reopened' => Heroicon::OutlinedArrowUturnLeft,
        'rated' => Heroicon::OutlinedStar,
    ];
@endphp

<aside class="alena-report-block">
    <h3 class="alena-report-title">{{ __('support.history') }}</h3>
    <ol class="alena-track-timeline">
        @foreach ($conversation->timeline()->reverse() as $item)
            <li class="alena-track-event">
                <span class="alena-track-event-icon">
                    <x-filament::icon :icon="$icons[$item['kind']] ?? Heroicon::OutlinedClock" />
                </span>
                <div class="alena-track-event-body">
                    <p class="alena-track-event-title">{{ $item['label'] }}</p>
                    @if ($item['detail'])
                        <p class="alena-track-event-detail">{{ $item['detail'] }}</p>
                    @endif
                    <p class="alena-track-event-meta">
                        {{ $item['at']?->timezone($timezone)->format('d/m/Y h:i A') }}@if ($item['actor']) · {{ $item['actor'] }}@endif
                    </p>
                </div>
            </li>
        @endforeach
    </ol>
</aside>
