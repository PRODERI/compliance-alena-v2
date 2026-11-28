<?php

namespace App\Services\Assistant;

use Illuminate\Support\Facades\Http;
use Throwable;

/** Anthropic, Messages API: POST /v1/messages con `system` y `messages`; el texto viene en content[] type "text". */
class AnthropicProvider implements ChatProvider
{
    public function reply(string $instructions, array $turns, string $model): string
    {
        $config = (array) config('assistant.providers.anthropic');

        if (blank($config['key'] ?? null)) {
            throw new AssistantUnavailable('Falta ANTHROPIC_API_KEY.');
        }

        try {
            $response = Http::withHeaders([
                'x-api-key' => (string) $config['key'],
                'anthropic-version' => (string) $config['version'],
            ])
                ->acceptJson()
                ->timeout((int) config('assistant.timeout'))
                ->post((string) $config['url'], [
                    'model' => $model,
                    'max_tokens' => (int) config('assistant.max_output_tokens'),
                    'system' => $instructions,
                    'messages' => $turns,
                ])
                ->throw()
                ->json();
        } catch (Throwable $e) {
            throw new AssistantUnavailable('Anthropic no respondió: '.$e->getMessage(), previous: $e);
        }

        $text = collect((array) ($response['content'] ?? []))->where('type', 'text')->pluck('text')->implode("\n");

        if (trim($text) === '') {
            throw new AssistantUnavailable('Anthropic respondió sin texto.');
        }

        return trim($text);
    }
}
