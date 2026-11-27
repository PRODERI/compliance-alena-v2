<?php

return [
    'welcome' => [
        'subject' => 'Bienvenido a :app',
        'title' => 'Bienvenido',
        'greeting' => 'Hola, :name.',
        'intro' => 'Se creó su cuenta en la plataforma. Para empezar, cree su contraseña con el botón de abajo.',
        'user' => 'Usuario',
        'action' => 'Crear mi contraseña',
        'expires' => '{1} El enlace vence en :hours hora.|[2,*] El enlace vence en :hours horas.',
        'expired' => 'Si el enlace ya venció, entre a :url y use «¿Olvidó su contraseña?».',
        'footer' => 'Este mensaje se generó automáticamente; por favor no lo responda.',
    ],
    'request' => [
        'name' => 'Evaluado',
        'identification' => 'Identificación',
        'code' => 'Código de solicitud',
        'date' => 'Fecha de solicitud',
        'comment' => 'Comentarios del cliente',
    ],
    'request_created' => [
        'subject' => 'Nueva solicitud de :type - :name',
        'title' => 'Nueva solicitud',
        'intro' => 'El cliente :company generó una nueva solicitud de :type.',
        'action' => 'Gestionar solicitud',
    ],
    'ddi_uploaded' => [
        'subject' => 'El cliente adjuntó documentos adicionales (DDI) - :name',
        'title' => 'Documentos adicionales recibidos',
        'intro' => 'El cliente adjuntó los documentos adicionales que se le pidieron para la debida diligencia intensificada.',
        'requested' => 'Documentos solicitados',
    ],
];
