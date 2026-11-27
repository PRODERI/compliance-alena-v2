<?php

/*
 * Marcas con las que salen los correos y PDF de actas (v1: remitente y logo escritos en el código según
 * el rol acoficum). Se usa la marca "acoficum" cuando quien creó el acta tiene el permiso acoficum.
 */
return [
    // Logo del encabezado de todos los correos (PNG, relativo a public/).
    'header_logo' => env('MAIL_HEADER_LOGO', 'img/logo-alena.png'),

    'default' => [
        'from_address' => env('MAIL_BRAND_DEFAULT_ADDRESS', env('MAIL_FROM_ADDRESS', 'noreply@example.com')),
        'from_name' => env('MAIL_BRAND_DEFAULT_NAME', 'PRODERI S.A.S.'),
        'company' => 'PRODERI S.A.S.',
        'logo' => env('MAIL_BRAND_DEFAULT_LOGO', 'img/logo-alena.png'),
    ],

    'acoficum' => [
        'from_address' => env('MAIL_BRAND_ACOFICUM_ADDRESS', env('MAIL_FROM_ADDRESS', 'noreply@example.com')),
        'from_name' => env('MAIL_BRAND_ACOFICUM_NAME', 'ACOFICUM'),
        'company' => 'ACOFICUM',
        'logo' => env('MAIL_BRAND_ACOFICUM_LOGO', 'img/logo-acoficum.png'),
    ],
];
