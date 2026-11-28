<?php

/*
 * Endurecimiento (P9). Todo se puede ajustar por entorno sin tocar el código.
 */
return [
    // Redirige a HTTPS y genera las URL con https (en producción, detrás del proxy o del certificado del servidor).
    'force_https' => (bool) env('SECURITY_FORCE_HTTPS', env('APP_ENV') === 'production'),

    // Cabeceras que se agregan a todas las respuestas.
    'headers' => [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        // Aísla la ventana de la plataforma de páginas abiertas desde ella (evita que manipulen la pestaña).
        'Cross-Origin-Opener-Policy' => 'same-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
        // Filament y Livewire usan scripts y estilos en línea: la política se limita a lo que no los rompe.
        'Content-Security-Policy' => env('SECURITY_CSP', "frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'"),
    ],

    // HSTS: solo en peticiones HTTPS. 0 lo desactiva.
    'hsts_max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),

    // Intentos por minuto de las rutas públicas o sensibles.
    'rate_limits' => [
        'meeting_signature_view' => (int) env('RATE_LIMIT_MEETING_SIGNATURE_VIEW', 30),
        'meeting_signature_submit' => (int) env('RATE_LIMIT_MEETING_SIGNATURE_SUBMIT', 10),
        // Página pública /verificar: pocos intentos por minuto para que no se puedan probar códigos al azar.
        'concept_verify' => (int) env('RATE_LIMIT_CONCEPT_VERIFY', 20),
        'ai_webhook' => (int) env('RATE_LIMIT_AI_WEBHOOK', 60),
        'downloads' => (int) env('RATE_LIMIT_DOWNLOADS', 120),
    ],

    // Contraseña común de todos los usuarios en una copia anonimizada para staging (staging:anonymize).
    'staging_password' => env('STAGING_PASSWORD'),

    // Contraseñas (restablecer, bienvenida y perfil): App\Support\PasswordPolicy. Mínimo 8 aunque se configure menos.
    'password_min_length' => (int) env('PASSWORD_MIN_LENGTH', 10),
    'password_mixed_case' => (bool) env('PASSWORD_MIXED_CASE', true),
    'password_numbers' => (bool) env('PASSWORD_NUMBERS', true),
    'password_symbols' => (bool) env('PASSWORD_SYMBOLS', true),
];
