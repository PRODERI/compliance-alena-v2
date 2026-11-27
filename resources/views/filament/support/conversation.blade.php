@php
    use Filament\Support\Icons\Heroicon;

    /** @var \App\Models\Support\Ticket $ticket */
    $ticket = $getRecord();
    $conversation = new \App\Services\Support\TicketConversation($ticket, auth()->user());
    $timezone = config('compliance.display_timezone');
    $format = fn ($date) => $date?->timezone($timezone)->format('d/m/Y h:i A');
    $initialFiles = $conversation->initialAttachments();
    $requesterIsMe = $ticket->requester_id === auth()->id();
@endphp

<div class="alena-chat">
    <article @class(['alena-chat-message', 'alena-chat-mine' => $requesterIsMe])>
        <p class="alena-chat-meta">
            <strong>{{ $requesterIsMe ? __('support.you') : $ticket->requester?->fullName() }}</strong>
            · {{ __('support.initial_request') }} · {{ $format($ticket->created_at) }}
        </p>
        <div class="alena-chat-bubble">
            <p class="alena-chat-body">{{ $ticket->description }}</p>
            @if (! empty($ticket->extra_data))
                <dl class="alena-chat-extra">
                    @foreach ((array) $ticket->extra_data as $key => $value)
                        @php($field = collect((array) $ticket->category?->form_fields)->firstWhere('key', $key))
                        <div><dt>{{ $field['label'] ?? $key }}</dt><dd>{{ is_array($value) ? implode(', ', $value) : $value }}</dd></div>
                    @endforeach
                </dl>
            @endif
            @if ($initialFiles !== [])
                <div class="alena-chat-files">
                    @foreach ($initialFiles as $file)
                        <a href="{{ $file['url'] }}" target="_blank" rel="noopener" class="alena-chat-file">
                            <x-filament::icon :icon="Heroicon::OutlinedPaperClip" class="alena-report-chip-icon" />{{ $file['name'] }}
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </article>

    @foreach ($conversation->messages() as $message)
        <article @class(['alena-chat-message', 'alena-chat-mine' => $message['mine'] && ! $message['internal'], 'alena-chat-internal' => $message['internal']])>
            <p class="alena-chat-meta">
                @if ($message['internal'])
                    <x-filament::icon :icon="Heroicon::OutlinedLockClosed" class="alena-report-chip-icon" />
                @endif
                <strong>{{ $message['author'] }}</strong>
                @if ($message['internal'])
                    · {{ __('support.internal_note') }}
                @endif
                · {{ $format($message['at']) }}
            </p>
            <div class="alena-chat-bubble">
                <p class="alena-chat-body">{{ $message['body'] }}</p>
                @if ($message['attachments'] !== [])
                    <div class="alena-chat-files">
                        @foreach ($message['attachments'] as $file)
                            <a href="{{ $file['url'] }}" target="_blank" rel="noopener" class="alena-chat-file">
                                <x-filament::icon :icon="Heroicon::OutlinedPaperClip" class="alena-report-chip-icon" />{{ $file['name'] }}
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        </article>
    @endforeach

    @if ($ticket->isClosed())
        <p class="alena-chat-notice">{{ __('support.closed_notice') }}</p>
    @elseif ($ticket->isResolved() && $ticket->closes_at)
        <p class="alena-chat-notice alena-chat-notice-warn">{{ __('support.resolved_notice', ['date' => $format($ticket->closes_at)]) }}</p>
    @endif
</div>
