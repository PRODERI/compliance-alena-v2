<?php

namespace App\Livewire;

use App\Filament\Resources\Support\MyTickets\MyTicketResource;
use App\Models\Assistant\Conversation;
use App\Models\Assistant\Message;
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
            // El navegador termina de mostrar el texto con suavidad y luego pide el render final ($refresh).
            $this->skipRender();
        } catch (AssistantUnavailable $e) {
            $this->error = $e->getMessage();
        }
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
                'description' => __('assistant.ticket.description', ['question' => $question, 'answer' => $answer ?? '—']),
            ]);
        }

        $this->redirect(MyTicketResource::getUrl('index', ['asistente' => 1]));
    }

    public function render(): View
    {
        return view('livewire.assistant-widget', [
            'messages' => $this->conversation()?->messages()->get() ?? collect(),
            'firstName' => Str::title(Str::before($this->user()->name, ' ')),
            'nudge' => [
                'enabled' => Setting::bool('nudge_enabled'),
                'everyMs' => max(1, Setting::int('nudge_every_minutes')) * 60_000,
                'visibleMs' => max(3, Setting::int('nudge_visible_seconds')) * 1000,
                'text' => (string) Setting::get('nudge_text'),
            ],
        ]);
    }

    public static function format(string $text): string
    {
        return Str::markdown($text, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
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
