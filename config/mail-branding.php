<?php

/*
 * Marcas con las que salen los correos y PDF de actas (v1: remitente y logo escritos en el código según
 * el rol acoficum). Se usa la marca "acoficum" cuando quien creó el acta tiene el permiso acoficum.
 */
return [
    'default' => [
        'from_address' => env('MAIL_BRAND_DEFAULT_ADDRESS', env('MAIL_FROM_ADDRESS', 'noreply@example.com')),
        'from_name' => env('MAIL_BRAND_DEFAULT_NAME', 'PRODERI S.A.S.'),
        'company' => 'PRODERI S.A.S.',
        'logo' => 'img/logo-proderi.png',
    ],

    'acoficum' => [
        'from_address' => env('MAIL_BRAND_ACOFICUM_ADDRESS', env('MAIL_FROM_ADDRESS', 'noreply@example.com')),
        'from_name' => env('MAIL_BRAND_ACOFICUM_NAME', 'ACOFICUM'),
        'company' => 'ACOFICUM',
        'logo' => 'img/logo-acoficum.png',
    ],
];
