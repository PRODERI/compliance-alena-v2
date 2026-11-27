@php
    use App\Filament\Resources\Support\Tickets\TicketResource;
    use Filament\Support\Icons\Heroicon;

    /** @var \App\Models\Support\Ticket $ticket */
    $ticket = $getRecord();
    $agentView = (bool) ($agentView ?? false);
    $timezone = config('compliance.display_timezone');
    $tone = match ($ticket->status->getColor()) {
        'success' => 'green',
        'warning' => 'yellow',
        'danger' => 'red',
        default => 'neutral',
    };
    $sla = $agentView ? TicketResource::slaState($ticket) : null;
    $facts = array_filter([
        __('support.summary.category') => $ticket->category?->name,
        __('support.summary.created') => $ticket->created_at?->timezone($timezone)->format('d/m/Y h:i A'),
        __('support.summary.requester') => $agentView ? $ticket->requester?->fullName() : null,
        __('support.summary.client') => $agentView ? $ticket->requester?->company?->name : null,
        __('support.summary.agent') => $agentView ? ($ticket->agent?->fullName() ?? __('support.summary.unassigned')) : null,
        __('support.summary.related') => $ticket->related?->code,
        __('support.summary.rating') => $ticket->rating ? $ticket->rating.' / 5' : null,
    ], fn ($value) => filled($value));
@endphp

<section class="alena-report-result alena-report-{{ $tone }}">
    <div class="alena-report-result-head">
        <x-filament::icon :icon="Heroicon::OutlinedChatBubbleLeftRight" class="alena-report-result-icon" />
        <div>
            <p class="alena-report-caption">{{ $ticket->code }}</p>
            <p class="alena-report-result-label">{{ $ticket->subject }}</p>
        </div>
    </div>

    <div class="alena-info-chips">
        <span class="alena-report-chip">
            <x-filament::icon :icon="Heroicon::OutlinedSignal" class="alena-report-chip-icon" />
            {{ $ticket->status->getLabel() }}
        </span>
        @if ($agentView)
            <span class="alena-report-chip">
                <x-filament::icon :icon="Heroicon::OutlinedFlag" class="alena-report-chip-icon" />
                {{ __('support.summary.priority') }}: {{ $ticket->priority?->getLabel() ?? __('support.summary.no_priority') }}
            </span>
            @if ($sla && $sla['label'] !== '—')
                <span @class(['alena-report-chip', 'alena-report-chip-warn' => in_array($sla['color'], ['danger', 'warning'], true)]) title="{{ $sla['tooltip'] }}">
                    <x-filament::icon :icon="Heroicon::OutlinedClock" class="alena-report-chip-icon" />
                    {{ $sla['label'] }}
                </span>
            @endif
        @endif
    </div>

    <dl class="alena-report-facts">
        @foreach ($facts as $label => $value)
            <div>
                <dt>{{ $label }}</dt>
                <dd>{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
</section>
