<?php

namespace App\Services\Assistant;

use App\Models\Assistant\Setting;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * OpenAI, Responses API en streaming: POST /v1/responses con `stream: true` e `input` (primer mensaje de rol
 * developer con las instrucciones y luego la conversación). El texto llega en eventos
 * `response.output_text.delta` (campo `delta`); `error` y `response.failed` cortan la respuesta.
 */
class OpenAiProvider implements ChatProvider
{
    use ReadsServerSentEvents;

    public function reply(string $instructions, array $turns, string $model, ?callable $onDelta = null): string
    {
        $config = (array) config('assistant.providers.openai');
        $key = Setting::apiKey('openai') ?? throw new AssistantUnavailable('Falta la clave de OpenAI.');
        $text = '';

        try {
            $body = Http::withToken($key)
                ->withOptions(['stream' => true])
                ->timeout((int) config('assistant.timeout'))
                ->post((string) $config['url'], [
                    'model' => $model,
                    'input' => [['role' => 'developer', 'content' => $instructions], ...$turns],
                    'max_output_tokens' => (int) config('assistant.max_output_tokens'),
                    'stream' => true,
                ])
                ->throw()
                ->toPsrResponse()
                ->getBody();

            foreach ($this->events($body) as $event) {
                $type = $event['type'] ?? null;

                if ($type === 'error' || $type === 'response.failed') {
                    throw new AssistantUnavailable('OpenAI devolvió un error: '.json_encode($event['error'] ?? $event['message'] ?? $type));
                }

                if ($type === 'response.output_text.delta') {
                    $delta = (string) ($event['delta'] ?? '');
                    $text .= $delta;

                    if ($delta !== '' && $onDelta !== null) {
                        $onDelta($delta);
                    }
                }
            }
        } catch (AssistantUnavailable $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new AssistantUnavailable('OpenAI no respondió: '.$e->getMessage(), previous: $e);
        }

        if (trim($text) === '') {
            throw new AssistantUnavailable('OpenAI respondió sin texto.');
        }

        return trim($text);
    }
}
