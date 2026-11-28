@php
    /** @var \App\Models\Assistant\Conversation $conversation */
    $conversation = $getRecord();
    $timezone = config('compliance.display_timezone');
@endphp

<div class="alena-chat">
    @foreach ($conversation->messages as $message)
        @php($isQuestion = $message->role === \App\Models\Assistant\Message::USER)
        <article @class(['alena-chat-message', 'alena-chat-mine' => ! $isQuestion])>
            <p class="alena-chat-meta">
                <strong>{{ $isQuestion ? $conversation->user?->fullName() : __('assistant.widget.title') }}</strong>
                · {{ $message->created_at?->timezone($timezone)->format('d/m/Y h:i A') }}
                @if (! $isQuestion && $message->model)
                    · {{ $message->model }}
                @endif
            </p>
            <div class="alena-chat-bubble">
                <p class="alena-chat-body">{{ $message->content }}</p>
            </div>
        </article>
    @endforeach
</div>
