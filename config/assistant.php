<?php

/*
 * Asistente de ayuda con IA. Lo que el negocio cambia sin desplegar (proveedor, modelo, instrucciones,
 * avisos, límites y la clave de API, cifrada) se edita en Configuración → Asistente y vive en
 * assistant_settings. Aquí quedan las direcciones de cada proveedor y, como respaldo, su clave en el .env:
 * se usa solo si no hay una guardada desde la aplicación.
 */
return [
    'providers' => [
        'openai' => [
            'label' => 'OpenAI',
            'url' => env('OPENAI_RESPONSES_URL', 'https://api.openai.com/v1/responses'),
            'key' => env('OPENAI_API_KEY'),
            'default_model' => env('OPENAI_MODEL', 'gpt-6.2-sol'),
            // Modelos que se ofrecen en Configuración → Asistente (id exacto → cómo se muestra).
            'models' => [
                'gpt-6.2-sol' => 'GPT-6.2 Sol · equilibrado entre calidad y costo (recomendado)',
                'gpt-6-luna' => 'GPT-6 Luna · el más económico y rápido',
                'gpt-6.2-astra' => 'GPT-6.2 Astra · el más capaz, más costoso',
            ],
        ],
        'anthropic' => [
            'label' => 'Anthropic (Claude)',
            'url' => env('ANTHROPIC_MESSAGES_URL', 'https://api.anthropic.com/v1/messages'),
            'key' => env('ANTHROPIC_API_KEY'),
            'version' => env('ANTHROPIC_VERSION', '2023-06-01'),
            'default_model' => env('ANTHROPIC_MODEL', 'claude-sonnet-5-5'),
            'models' => [
                'claude-sonnet-5-5' => 'Claude Sonnet 5.5 · equilibrado entre calidad y costo (recomendado)',
                'claude-haiku-5-5' => 'Claude Haiku 5.5 · el más económico y rápido',
                'claude-opus-5-5' => 'Claude Opus 5.5 · el más capaz, más costoso',
            ],
        ],
    ],

    // Carpeta dentro de public/ con los videos guía (.mp4) que se pueden asociar a las secciones del manual.
    'videos_path' => 'videos/guias',

    // Segundos de espera a la respuesta del proveedor.
    'timeout' => (int) env('ASSISTANT_TIMEOUT', 30),

    // Largo máximo de la respuesta (tokens) y cuántos mensajes previos se envían como contexto.
    'max_output_tokens' => (int) env('ASSISTANT_MAX_OUTPUT_TOKENS', 800),
    'history_messages' => (int) env('ASSISTANT_HISTORY_MESSAGES', 12),

    // Largo máximo de una pregunta.
    'max_question_length' => 2000,
];
