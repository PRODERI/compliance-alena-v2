@php
    use App\Livewire\AssistantWidget;
    use Filament\Support\Icons\Heroicon;
@endphp

<div
    class="alena-assistant"
    x-data="{
        open: false,
        nudge: false,
        init() {
            const cfg = @js($nudge);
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
                <button type="button" class="alena-assistant-icon-btn" wire:click="newChat" title="{{ __('assistant.widget.new_chat') }}" aria-label="{{ __('assistant.widget.new_chat') }}">
                    <x-filament::icon :icon="Heroicon::OutlinedArrowPath" />
                </button>
            @endif
            <button type="button" class="alena-assistant-icon-btn" x-on:click="open = false" aria-label="{{ __('assistant.widget.close') }}">
                <x-filament::icon :icon="Heroicon::OutlinedXMark" />
            </button>
        </header>

        <div class="alena-assistant-messages" x-ref="messages" x-init="$watch('open', () => scroll())" x-effect="$wire.question; $nextTick(() => scroll())">
            <article class="alena-chat-message">
                <div class="alena-chat-bubble"><p class="alena-chat-body">{{ __('assistant.widget.welcome', ['name' => $firstName]) }}</p></div>
            </article>

            @foreach ($messages as $message)
                @if ($message->role === \App\Models\Assistant\Message::USER)
                    <article class="alena-chat-message alena-chat-mine">
                        <div class="alena-chat-bubble"><p class="alena-chat-body">{{ $message->content }}</p></div>
                    </article>
                @else
                    <article class="alena-chat-message">
                        <div class="alena-chat-bubble alena-assistant-answer">{!! AssistantWidget::format($message->content) !!}</div>
                    </article>
                @endif
            @endforeach

            <article class="alena-chat-message" wire:loading.flex wire:target="send">
                <div class="alena-chat-bubble"><p class="alena-chat-body alena-assistant-thinking">{{ __('assistant.widget.thinking') }}</p></div>
            </article>

            @if ($error)
                <p class="alena-chat-notice alena-chat-notice-warn">{{ $error }}</p>
            @endif
        </div>

        @if ($messages->isNotEmpty())
            <button type="button" class="alena-assistant-ticket" wire:click="openTicket">
                <x-filament::icon :icon="Heroicon::OutlinedLifebuoy" class="alena-report-chip-icon" />
                {{ __('assistant.widget.ticket') }}
            </button>
        @endif

        <form class="alena-assistant-form" wire:submit="send">
            <textarea
                x-ref="input"
                wire:model="question"
                rows="2"
                maxlength="{{ config('assistant.max_question_length') }}"
                placeholder="{{ __('assistant.widget.placeholder') }}"
                x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $wire.send(); }"
            ></textarea>
            <button type="submit" class="alena-assistant-send" wire:loading.attr="disabled" wire:target="send" aria-label="{{ __('assistant.widget.send') }}">
                <x-filament::icon :icon="Heroicon::OutlinedPaperAirplane" />
            </button>
        </form>
        @error('question') <p class="alena-assistant-error">{{ $message }}</p> @enderror
        <p class="alena-assistant-disclaimer">{{ __('assistant.widget.disclaimer') }}</p>
    </section>

    <button type="button" class="alena-assistant-fab" x-on:click="toggle()" aria-label="{{ __('assistant.widget.open') }}" x-bind:aria-expanded="open">
        <x-filament::icon :icon="Heroicon::OutlinedChatBubbleOvalLeftEllipsis" x-show="! open" />
        <x-filament::icon :icon="Heroicon::OutlinedXMark" x-show="open" x-cloak />
    </button>
</div>
