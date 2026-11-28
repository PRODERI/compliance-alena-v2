<?php

namespace App\Services\Assistant;

/** Un proveedor de IA que responde una conversación. */
interface ChatProvider
{
    /**
     * @param  string  $instructions  Instrucciones del asistente (system prompt ya armado para quien pregunta).
     * @param  list<array{role: 'user'|'assistant', content: string}>  $turns  Conversación, terminando en la pregunta.
     *
     * @throws AssistantUnavailable si no hay clave o el proveedor no responde.
     */
    public function reply(string $instructions, array $turns, string $model): string;
}
