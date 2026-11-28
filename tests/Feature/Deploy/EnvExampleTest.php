<?php

use Dotenv\Dotenv;

it('.env.example se lee sin perder valores que empiezan por #', function () {
    // Sin comillas, "VAR=#95C11F" se lee como comentario y la variable queda vacía (así falló el CI).
    $values = Dotenv::parse((string) file_get_contents(base_path('.env.example')));

    foreach (['BRANDING_COLOR_NAVY', 'BRANDING_COLOR_GREEN', 'BRANDING_COLOR_YELLOW', 'BRANDING_COLOR_RED'] as $key) {
        expect($values[$key] ?? '')->toStartWith('#');
    }
});

it('los colores de la marca usan su valor por defecto si la variable está vacía', function () {
    putenv('BRANDING_COLOR_GREEN=');
    $_ENV['BRANDING_COLOR_GREEN'] = $_SERVER['BRANDING_COLOR_GREEN'] = '';

    try {
        expect((require config_path('branding.php'))['colors']['green'])->toBe('#95C11F');
    } finally {
        putenv('BRANDING_COLOR_GREEN');
        unset($_ENV['BRANDING_COLOR_GREEN'], $_SERVER['BRANDING_COLOR_GREEN']);
    }
});
