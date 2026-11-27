<?php

return [
    /*
     * Formato aceptado para el celular de los usuarios (v1: 10 dígitos con indicativo opcional).
     */
    'mobile_pattern' => env('COMPLIANCE_MOBILE_PATTERN', '/^(\+\d{1,3}[- ]?)?\d{10}$/'),

    /*
     * Disco y carpeta donde se guarda la imagen de firma del perfil (usada en el concepto PDF).
     */
    'signatures' => [
        'disk' => env('COMPLIANCE_SIGNATURES_DISK', 'public'),
        'directory' => env('COMPLIANCE_SIGNATURES_DIRECTORY', 'signatures'),
    ],
];
