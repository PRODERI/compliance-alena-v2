<?php

namespace App\Services\Assistant;

use App\Models\Assistant\Setting;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Anthropic, Messages API en streaming: POST /v1/messages con `stream: true`, `system` y `messages`. El texto
 * llega en eventos `content_block_delta` (delta de tipo `text_delta`); `error` corta la respuesta.
 */
class AnthropicProvider implements ChatProvider
{
    use ReadsServerSentEvents;

    public function reply(string $instructions, array $turns, string $model, ?callable $onDelta = null): string
    {
        $config = (array) config('assistant.providers.anthropic');
        $key = Setting::apiKey('anthropic') ?? throw new AssistantUnavailable('Falta la clave de Anthropic.');
        $text = '';

        try {
            $body = Http::withHeaders([
                'x-api-key' => $key,
                'anthropic-version' => (string) $config['version'],
            ])
                ->withOptions(['stream' => true])
                ->timeout((int) config('assistant.timeout'))
                ->post((string) $config['url'], [
                    'model' => $model,
                    'max_tokens' => (int) config('assistant.max_output_tokens'),
                    'system' => $instructions,
                    'messages' => $turns,
                    'stream' => true,
                ])
                ->throw()
                ->toPsrResponse()
                ->getBody();

            foreach ($this->events($body) as $event) {
                $type = $event['type'] ?? null;

                if ($type === 'error') {
                    throw new AssistantUnavailable('Anthropic devolvió un error: '.json_encode($event['error'] ?? null));
                }

                if ($type === 'content_block_delta' && ($event['delta']['type'] ?? null) === 'text_delta') {
                    $delta = (string) ($event['delta']['text'] ?? '');
                    $text .= $delta;

                    if ($delta !== '' && $onDelta !== null) {
                        $onDelta($delta);
                    }
                }
            }
        } catch (AssistantUnavailable $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new AssistantUnavailable('Anthropic no respondió: '.$e->getMessage(), previous: $e);
        }

        if (trim($text) === '') {
            throw new AssistantUnavailable('Anthropic respondió sin texto.');
        }

        return trim($text);
    }
}
