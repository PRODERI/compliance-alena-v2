@php
    /** @var \App\Models\Support\Ticket $ticket */
    $ticket = $getRecord();
    $conversation = new \App\Services\Support\TicketConversation($ticket, auth()->user());
    $timezone = config('compliance.display_timezone');
    $format = fn ($date) => $date?->timezone($timezone)->format('d/m/Y h:i A');
@endphp

<aside>
    <div style="font-weight: 600; margin-bottom: .75rem;">{{ __('support.history') }}</div>
    <ol style="list-style: none; margin: 0; padding: 0 0 0 1rem; border-left: 2px solid var(--gray-200);">
        @foreach ($conversation->timeline() as $item)
            <li style="margin-bottom: .75rem;">
                <div style="font-weight: 600; font-size: .875rem;">{{ $item['label'] }}</div>
                @if ($item['detail'])
                    <div style="font-size: .875rem;">{{ $item['detail'] }}</div>
                @endif
                <div style="font-size: .75rem; color: var(--gray-500);">
                    {{ $format($item['at']) }}@if ($item['actor']) · {{ $item['actor'] }}@endif
                </div>
            </li>
        @endforeach
    </ol>
</aside>
