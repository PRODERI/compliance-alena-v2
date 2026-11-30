<?php

namespace App\Services\Assistant;

use App\Models\Assistant\Conversation;
use App\Models\Assistant\Message;
use App\Models\Assistant\Section;
use App\Models\Assistant\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Asistente de ayuda. A cada persona se le dan solo las secciones del manual que permiten sus permisos, así
 * responde sobre lo que ella puede hacer y no explica pantallas ajenas. No consulta datos de solicitudes ni
 * de clientes: solo explica cómo usar la aplicación.
 */
class AssistantService
{
    /** @var array<string, class-string<ChatProvider>> */
    public const PROVIDERS = [
        'openai' => OpenAiProvider::class,
        'anthropic' => AnthropicProvider::class,
    ];

    public static function enabled(): bool
    {
        return Setting::bool('enabled');
    }

    /** Instrucciones completas para quien pregunta: las base, quién es y el manual que le corresponde. */
    public function instructionsFor(User $user): string
    {
        $roles = $user->roles->pluck('title')->filter()->implode(', ');
        $sections = Section::visibleTo($user);
        $manual = $sections
            ->map(fn (Section $section) => "### {$section->title}\n".trim($section->body).$this->videoLines($section))
            ->implode("\n\n");
        $hasVideos = $sections->contains(fn (Section $section) => $section->guideVideos() !== []);

        return implode("\n\n", [
            trim((string) Setting::get('system_prompt')),
            __('assistant.prompt.who', [
                'name' => $user->name,
                'roles' => $roles !== '' ? $roles : __('assistant.prompt.no_role'),
                'kind' => $user->company?->is_internal ? __('assistant.prompt.internal') : __('assistant.prompt.client'),
            ]),
            __('assistant.prompt.manual_heading')."\n\n".($manual !== '' ? $manual : __('assistant.prompt.no_manual')),
            __('assistant.prompt.rules').($hasVideos ? "\n".__('assistant.prompt.videos_rule') : ''),
        ]);
    }

    private function videoLines(Section $section): string
    {
        $lines = collect($section->guideVideos())->map(fn (array $video, string $key) => "- {$video['title']}: [[video:{$key}]]");

        return $lines->isEmpty() ? '' : "\n".__('assistant.prompt.videos_heading')."\n".$lines->implode("\n");
    }

    /**
     * Responde la pregunta y guarda pregunta y respuesta en la conversación (nueva si no se pasa una). Con
     * $onDelta, cada fragmento de la respuesta se entrega apenas llega, para mostrarla mientras se escribe.
     *
     * @param  (callable(string): void)|null  $onDelta
     *
     * @throws AssistantUnavailable
     */
    public function ask(User $user, string $question, ?Conversation $conversation = null, ?callable $onDelta = null): Message
    {
        $question = trim(mb_substr($question, 0, (int) config('assistant.max_question_length')));
        $limiterKey = 'assistant:'.$user->getKey();

        if ($conversation?->isClosed()) {
            $conversation = null;
        }

        if (RateLimiter::tooManyAttempts($limiterKey, max(1, Setting::int('hourly_limit')))) {
            throw new AssistantUnavailable(__('assistant.errors.limit'));
        }
        RateLimiter::hit($limiterKey, 3600);

        $previous = $conversation?->messages()->reorder()->latest('id')->limit(max(0, (int) config('assistant.history_messages') - 1))->get()->reverse()
            ->map(fn (Message $message) => ['role' => $message->role === Message::ASSISTANT ? 'assistant' : 'user', 'content' => $message->content])
            ->values()->all() ?? [];
        $turns = [...$previous, ['role' => 'user', 'content' => $question]];

        $providerKey = (string) Setting::get('provider');
        $model = (string) Setting::get('model');

        try {
            $answer = $this->provider($providerKey)->reply($this->instructionsFor($user), $turns, $model, $onDelta);
        } catch (AssistantUnavailable $e) {
            Log::warning('Asistente sin respuesta', ['provider' => $providerKey, 'error' => $e->getMessage()]);

            throw new AssistantUnavailable(__('assistant.errors.unavailable'), previous: $e);
        }

        // Pregunta y respuesta se guardan juntas: si el proveedor falla, no queda una pregunta suelta.
        $conversation ??= Conversation::create(['user_id' => $user->getKey()]);
        $conversation->messages()->create(['role' => Message::USER, 'content' => $question]);
        $conversation->touch();

        return $conversation->messages()->create([
            'role' => Message::ASSISTANT, 'content' => $answer, 'provider' => $providerKey, 'model' => $model,
        ]);
    }

    private function provider(string $key): ChatProvider
    {
        $class = self::PROVIDERS[$key] ?? throw new AssistantUnavailable("Proveedor desconocido: {$key}");

        return app($class);
    }
}
