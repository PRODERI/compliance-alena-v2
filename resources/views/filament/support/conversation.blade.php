@php
    /** @var \App\Models\Support\Ticket $ticket */
    $ticket = $getRecord();
    $conversation = new \App\Services\Support\TicketConversation($ticket, auth()->user());
    $timezone = config('compliance.display_timezone');
    $format = fn ($date) => $date?->timezone($timezone)->format('d/m/Y h:i A');
    $card = 'border: 1px solid var(--gray-200); border-radius: .75rem; padding: 1rem;';
@endphp

<div style="display: flex; flex-direction: column; gap: .75rem; min-width: 0;">
    <div style="display: contents;">
        <div style="{{ $card }}">
            <div style="font-size: .75rem; color: var(--gray-500);">
                {{ __('support.initial_request') }} · {{ $format($ticket->created_at) }}
            </div>
            <div style="margin-top: .5rem; white-space: pre-line; overflow-wrap: anywhere;">{{ $ticket->description }}</div>
            @if (! empty($ticket->extra_data))
                <dl style="margin-top: .75rem; font-size: .875rem;">
                    @foreach ((array) $ticket->extra_data as $key => $value)
                        @php($field = collect((array) $ticket->category?->form_fields)->firstWhere('key', $key))
                        <div><dt style="display: inline; font-weight: 600;">{{ $field['label'] ?? $key }}:</dt> <dd style="display: inline;">{{ is_array($value) ? implode(', ', $value) : $value }}</dd></div>
                    @endforeach
                </dl>
            @endif
            @php($initialFiles = $conversation->initialAttachments())
            @if ($initialFiles !== [])
                <ul style="margin-top: .75rem; font-size: .875rem;">
                    @foreach ($initialFiles as $file)
                        <li><a href="{{ $file['url'] }}" style="color: var(--primary-600); text-decoration: underline;">{{ $file['name'] }}</a></li>
                    @endforeach
                </ul>
            @endif
        </div>

        @foreach ($conversation->messages() as $message)
            <div style="{{ $card }} {{ $message['internal'] ? 'background: var(--warning-50); border-color: var(--warning-300);' : ($message['mine'] ? 'background: var(--primary-50);' : '') }}">
                <div style="font-size: .75rem; color: var(--gray-500);">
                    {{ $message['author'] }} · {{ $format($message['at']) }}
                    @if ($message['internal'])
                        · <strong style="color: var(--warning-700);">{{ __('support.internal_note') }}</strong>
                    @endif
                </div>
                <div style="margin-top: .5rem; white-space: pre-line; overflow-wrap: anywhere;">{{ $message['body'] }}</div>
                @if ($message['attachments'] !== [])
                    <ul style="margin-top: .75rem; font-size: .875rem;">
                        @foreach ($message['attachments'] as $file)
                            <li><a href="{{ $file['url'] }}" style="color: var(--primary-600); text-decoration: underline;">{{ $file['name'] }}</a></li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endforeach

        @if ($ticket->isClosed())
            <div style="{{ $card }} background: var(--gray-50); font-size: .875rem;">{{ __('support.closed_notice') }}</div>
        @elseif ($ticket->isResolved() && $ticket->closes_at)
            <div style="{{ $card }} background: var(--warning-50); font-size: .875rem;">
                {{ __('support.resolved_notice', ['date' => $format($ticket->closes_at)]) }}
            </div>
        @endif
    </div>

</div>
