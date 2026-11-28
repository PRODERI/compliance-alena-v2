@php
    use App\Livewire\AssistantWidget;
    use Filament\Support\Icons\Heroicon;
@endphp

<div
    class="alena-assistant"
    x-data="{
        open: false,
        nudge: false,
        draft: '',
        pending: null,
        init() {
            const cfg = @js($nudge);
            new MutationObserver(() => this.scroll()).observe(this.$refs.messages, { childList: true, subtree: true, characterData: true });
            if (! cfg.enabled || sessionStorage.getItem('alena-assistant-nudge-off')) return;
            setInterval(() => {
                if (this.open || sessionStorage.getItem('alena-assistant-nudge-off')) return;
                this.nudge = true;
                setTimeout(() => this.nudge = false, cfg.visibleMs);
            }, cfg.everyMs);
        },
        toggle() {
            this.open = ! this.open;
            this.nudge = false;
            if (this.open) this.$nextTick(() => { this.$refs.input?.focus(); this.scroll(); });
        },
        hideNudge() {
            this.nudge = false;
            sessionStorage.setItem('alena-assistant-nudge-off', '1');
        },
        scroll() {
            const box = this.$refs.messages;
            if (box) box.scrollTop = box.scrollHeight;
        },
        send() {
            const question = this.draft.trim();
            if (! question || this.pending) return;
            this.pending = question;
            this.draft = '';
            this.$refs.stream.innerHTML = '';
            this.$nextTick(() => this.scroll());
            $wire.send(question).then(() => {
                if ($wire.error) this.draft = question;
                this.pending = null;
                this.$nextTick(() => { this.$refs.input?.focus(); this.scroll(); });
            });
        },
    }"
    x-on:keydown.escape.window="open = false"
>
    <div class="alena-assistant-nudge" x-show="nudge && ! open" x-transition x-cloak role="status">
        <button type="button" class="alena-assistant-nudge-text" x-on:click="toggle()">{{ $nudge['text'] }}</button>
        <button type="button" class="alena-assistant-nudge-close" x-on:click="hideNudge()" aria-label="{{ __('assistant.widget.nudge_close') }}">
            <x-filament::icon :icon="Heroicon::OutlinedXMark" />
        </button>
    </div>

    <section class="alena-assistant-panel" x-show="open" x-transition x-cloak aria-label="{{ __('assistant.widget.title') }}">
        <header class="alena-assistant-header">
            <span class="alena-assistant-avatar"><x-filament::icon :icon="Heroicon::OutlinedSparkles" /></span>
            <div class="alena-assistant-heading">
                <p class="alena-assistant-title">{{ __('assistant.widget.title') }}</p>
                <p class="alena-assistant-subtitle">{{ __('assistant.widget.subtitle') }}</p>
            </div>
            @if ($messages->isNotEmpty())
                <button type="button" class="alena-assistant-icon-btn" wire:click="newChat" x-bind:disabled="pending" title="{{ __('assistant.widget.new_chat') }}" aria-label="{{ __('assistant.widget.new_chat') }}">
                    <x-filament::icon :icon="Heroicon::OutlinedArrowPath" />
                </button>
            @endif
            <button type="button" class="alena-assistant-icon-btn" x-on:click="open = false" aria-label="{{ __('assistant.widget.close') }}">
                <x-filament::icon :icon="Heroicon::OutlinedXMark" />
            </button>
        </header>

        <div class="alena-assistant-messages" x-ref="messages" aria-live="polite">
            <article class="alena-chat-message">
                <div class="alena-chat-bubble"><p class="alena-chat-body">{{ __('assistant.widget.welcome', ['name' => $firstName]) }}</p></div>
            </article>

            @foreach ($messages as $message)
                @if ($message->role === \App\Models\Assistant\Message::USER)
                    <article class="alena-chat-message alena-chat-mine" wire:key="m-{{ $message->id }}">
                        <div class="alena-chat-bubble"><p class="alena-chat-body">{{ $message->content }}</p></div>
                    </article>
                @else
                    <article class="alena-chat-message" wire:key="m-{{ $message->id }}">
                        <div class="alena-chat-bubble alena-assistant-answer">{!! AssistantWidget::format($message->content) !!}</div>
                    </article>
                @endif
            @endforeach

            @if ($error)
                <p class="alena-chat-notice alena-chat-notice-warn">{{ $error }}</p>
            @endif

            {{-- Mientras responde: la pregunta al instante, los puntos de "escribiendo" y el texto a medida que llega. --}}
            <div class="alena-assistant-live" x-show="pending" x-cloak wire:ignore>
                <article class="alena-chat-message alena-chat-mine">
                    <div class="alena-chat-bubble"><p class="alena-chat-body" x-text="pending"></p></div>
                </article>
                <article class="alena-chat-message">
                    <div class="alena-chat-bubble alena-assistant-answer">
                        <span class="alena-typing" aria-label="{{ __('assistant.widget.thinking') }}"><i></i><i></i><i></i></span>
                        <p class="alena-assistant-stream" x-ref="stream" wire:stream="answer"></p>
                    </div>
                </article>
            </div>
        </div>

        @if ($messages->isNotEmpty())
            <button type="button" class="alena-assistant-ticket" wire:click="openTicket" x-show="! pending">
                <x-filament::icon :icon="Heroicon::OutlinedLifebuoy" class="alena-report-chip-icon" />
                {{ __('assistant.widget.ticket') }}
            </button>
        @endif

        <form class="alena-assistant-form" x-on:submit.prevent="send()">
            <textarea
                x-ref="input"
                x-model="draft"
                rows="2"
                maxlength="{{ config('assistant.max_question_length') }}"
                placeholder="{{ __('assistant.widget.placeholder') }}"
                x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); send(); }"
            ></textarea>
            <button type="submit" class="alena-assistant-send" x-bind:disabled="pending || ! draft.trim()" aria-label="{{ __('assistant.widget.send') }}">
                <x-filament::icon :icon="Heroicon::OutlinedPaperAirplane" />
            </button>
        </form>
        <p class="alena-assistant-disclaimer">{{ __('assistant.widget.disclaimer') }}</p>
    </section>

    <button type="button" class="alena-assistant-fab" x-on:click="toggle()" aria-label="{{ __('assistant.widget.open') }}" x-bind:aria-expanded="open">
        <x-filament::icon :icon="Heroicon::OutlinedChatBubbleOvalLeftEllipsis" x-show="! open" />
        <x-filament::icon :icon="Heroicon::OutlinedXMark" x-show="open" x-cloak />
    </button>
</div>
