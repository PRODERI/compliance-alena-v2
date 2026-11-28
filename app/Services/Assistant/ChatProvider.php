<?php

namespace App\Services\Assistant;

/** Un proveedor de IA que responde una conversación, entregando el texto por partes a medida que lo escribe. */
interface ChatProvider
{
    /**
     * @param  string  $instructions  Instrucciones del asistente (system prompt ya armado para quien pregunta).
     * @param  list<array{role: 'user'|'assistant', content: string}>  $turns  Conversación, terminando en la pregunta.
     * @param  (callable(string): void)|null  $onDelta  Recibe cada fragmento de texto apenas llega.
     * @return string La respuesta completa.
     *
     * @throws AssistantUnavailable si no hay clave o el proveedor no responde.
     */
    public function reply(string $instructions, array $turns, string $model, ?callable $onDelta = null): string;
}
