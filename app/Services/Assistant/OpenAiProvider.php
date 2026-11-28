<?php

namespace App\Services\Assistant;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * OpenAI, Responses API: POST /v1/responses con `input` (primer mensaje de rol developer con las
 * instrucciones y luego la conversación). El texto viene en output[] → type "message" → content[] →
 * type "output_text".
 */
class OpenAiProvider implements ChatProvider
{
    public function reply(string $instructions, array $turns, string $model): string
    {
        $config = (array) config('assistant.providers.openai');

        if (blank($config['key'] ?? null)) {
            throw new AssistantUnavailable('Falta OPENAI_API_KEY.');
        }

        try {
            $response = Http::withToken((string) $config['key'])
                ->acceptJson()
                ->timeout((int) config('assistant.timeout'))
                ->post((string) $config['url'], [
                    'model' => $model,
                    'input' => [['role' => 'developer', 'content' => $instructions], ...$turns],
                    'max_output_tokens' => (int) config('assistant.max_output_tokens'),
                ])
                ->throw()
                ->json();
        } catch (Throwable $e) {
            throw new AssistantUnavailable('OpenAI no respondió: '.$e->getMessage(), previous: $e);
        }

        $text = collect((array) ($response['output'] ?? []))
            ->where('type', 'message')
            ->flatMap(fn (array $item) => (array) ($item['content'] ?? []))
            ->where('type', 'output_text')
            ->pluck('text')
            ->implode("\n");

        if (trim($text) === '') {
            throw new AssistantUnavailable('OpenAI respondió sin texto.');
        }

        return trim($text);
    }
}
