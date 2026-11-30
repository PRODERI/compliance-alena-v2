<?php

namespace App\Livewire;

use App\Filament\Resources\Support\MyTickets\MyTicketResource;
use App\Models\Assistant\Conversation;
use App\Models\Assistant\Message;
use App\Models\Assistant\Section;
use App\Models\Assistant\Setting;
use App\Models\User;
use App\Services\Assistant\AssistantService;
use App\Services\Assistant\AssistantUnavailable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Botón flotante del asistente de ayuda en todas las pantallas. La conversación en curso se recuerda en la
 * sesión; "Empezar de nuevo" abre otra. Si no se resuelve, lleva a crear un ticket con la pregunta ya escrita.
 */
class AssistantWidget extends Component
{
    private const SESSION_KEY = 'assistant.conversation_id';

    public ?string $error = null;

    /** Al cargar la página, una conversación que quedó sin actividad se cierra con su despedida. */
    public function mount(): void
    {
        $conversation = $this->conversation();

        if ($conversation?->isIdle()) {
            $conversation->close();
        }
    }

    /**
     * Responde la pregunta mostrando el texto mientras se escribe (wire:stream="answer"). Cada fragmento va
     * escapado porque Livewire lo inserta como HTML. Si falla, se devuelve el error y la pregunta no se guarda.
     */
    public function send(string $question): void
    {
        $question = trim($question);
        $this->error = null;

        if ($question === '') {
            return;
        }

        try {
            $message = app(AssistantService::class)->ask($this->user(), mb_substr($question, 0, (int) config('assistant.max_question_length')), $this->conversation(),
                fn (string $delta) => $this->stream(e($delta), name: 'answer'));
            session()->put(self::SESSION_KEY, $message->conversation_id);
            $this->dispatch('assistant-activity', closesInMs: $this->closesInMs());
            // El navegador termina de mostrar el texto con suavidad y luego pide el render final ($refresh).
            $this->skipRender();
        } catch (AssistantUnavailable $e) {
            $this->error = $e->getMessage();
        }
    }

    /**
     * El navegador avisa que pasó el tiempo sin actividad: se cierra con la despedida. Si el reloj del navegador
     * se adelantó, solo se le devuelve cuánto falta.
     */
    public function closeIdle(): void
    {
        $conversation = $this->conversation();

        if ($conversation === null || $conversation->isClosed()) {
            $this->skipRender();

            return;
        }

        if ($conversation->isIdle()) {
            $conversation->close();

            return;
        }

        $this->dispatch('assistant-activity', closesInMs: $this->closesInMs());
        $this->skipRender();
    }

    public function newChat(): void
    {
        session()->forget(self::SESSION_KEY);
        $this->reset('error');
    }

    /** Lleva a Mis tickets con el formulario del ticket ya lleno con la última pregunta y su respuesta. */
    public function openTicket(): void
    {
        $messages = $this->conversation()?->messages()->get();
        $question = $messages?->where('role', Message::USER)->last()?->content;
        $answer = $messages?->where('role', Message::ASSISTANT)->last()?->content;

        if ($question !== null) {
            session()->put('assistant.ticket_draft', [
                'subject' => Str::limit(__('assistant.ticket.subject', ['question' => $question]), 150),
                'description' => __('assistant.ticket.description', ['question' => $question, 'answer' => $answer !== null ? Section::withoutVideoMarkers($answer) : '—']),
            ]);
        }

        $this->redirect(MyTicketResource::getUrl('index', ['asistente' => 1]));
    }

    public function render(): View
    {
        $conversation = $this->conversation();

        return view('livewire.assistant-widget', [
            'messages' => $conversation?->messages()->get() ?? collect(),
            'videos' => Section::guideVideosFor($this->user()),
            'ended' => $conversation?->isClosed() ?? false,
            'closesInMs' => $this->closesInMs(),
            'firstName' => Str::title(Str::before($this->user()->name, ' ')),
            'nudge' => [
                'enabled' => Setting::bool('nudge_enabled'),
                'everyMs' => max(1, Setting::int('nudge_every_minutes')) * 60_000,
                'visibleMs' => max(3, Setting::int('nudge_visible_seconds')) * 1000,
                'text' => (string) Setting::get('nudge_text'),
            ],
        ]);
    }

    /**
     * Respuesta en HTML. Cada marcador [[video:nombre]] se vuelve un reproductor solo si el video es de una
     * sección que esta persona puede ver; los demás se quitan.
     *
     * @param  array<string, array{title: string, url: string, poster?: string|null}>  $videos
     */
    public static function format(string $text, array $videos = []): string
    {
        $html = Str::markdown($text, ['html_input' => 'escape', 'allow_unsafe_links' => false]);

        $html = (string) preg_replace_callback('#<p>\s*\[\[video:([A-Za-z0-9._-]+)\]\]\s*</p>#', fn (array $m) => self::player($videos[$m[1]] ?? null), $html);

        return (string) preg_replace_callback('#\[\[video:([A-Za-z0-9._-]+)\]\]#', fn (array $m) => self::player($videos[$m[1]] ?? null), $html);
    }

    /** @param  array{title: string, url: string, poster?: string|null}|null  $video */
    private static function player(?array $video): string
    {
        return $video === null ? '' : view('livewire.partials.assistant-video', $video + ['poster' => null])->render();
    }

    /** Cuánto falta para el cierre automático de la conversación abierta (null si no hay una abierta). */
    private function closesInMs(): ?int
    {
        $conversation = $this->conversation();

        if ($conversation === null || $conversation->isClosed() || $conversation->updated_at === null) {
            return null;
        }

        $closesAt = $conversation->updated_at->copy()->addMinutes(max(1, Setting::int('auto_close_minutes')));

        return max(0, (int) now()->diffInMilliseconds($closesAt, false)) + 1000;
    }

    private function conversation(): ?Conversation
    {
        $id = session(self::SESSION_KEY);

        return $id ? Conversation::query()->whereKey($id)->where('user_id', $this->user()->getKey())->first() : null;
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
