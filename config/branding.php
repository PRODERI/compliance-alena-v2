<?php

/*
 * Identidad visual de Alena Compliance (diseño "semáforo de cumplimiento"). Los colores salen del logo:
 * el azul noche estructura la interfaz y verde, amarillo y rojo se usan solo como semáforo de estado.
 * El tema (resources/css/filament/app/theme.css) los lee como variables CSS --alena-*.
 */
return [
    'name' => env('APP_NAME', 'Alena Compliance'),

    'logo' => env('BRANDING_LOGO', 'img/logo-alena.svg'),

    // Foto de fondo del panel izquierdo del inicio de sesión (la de v1). Vacío: solo el color azul noche.
    'login_image' => env('BRANDING_LOGIN_IMAGE', 'img/login-fondo.jpg'),

    'font' => env('BRANDING_FONT', 'Montserrat'),

    'colors' => [
        'navy' => env('BRANDING_COLOR_NAVY') ?: '#17222E',
        'green' => env('BRANDING_COLOR_GREEN') ?: '#95C11F',
        'yellow' => env('BRANDING_COLOR_YELLOW') ?: '#FBBE12',
        'red' => env('BRANDING_COLOR_RED') ?: '#E30613',
        // Fondo de las páginas y de las cajas de ayuda.
        'page' => env('BRANDING_COLOR_PAGE') ?: '#F5F6F8',
        'help' => env('BRANDING_COLOR_HELP') ?: '#EAF0F7',
    ],
];
