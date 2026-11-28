<?php

return [
    // Pie de todos los correos.
    'footer' => [
        'automatic' => 'Este mensaje se generó automáticamente; por favor no lo responda.',
        'tagline' => 'Plataforma de debida diligencia',
    ],
    'welcome' => [
        'subject' => 'Bienvenido a :app',
        'title' => 'Bienvenido',
        'greeting' => 'Hola, :name.',
        'intro' => 'Se creó su cuenta en la plataforma. Para empezar, cree su contraseña con el botón de abajo.',
        'user' => 'Usuario',
        'action' => 'Crear mi contraseña',
        'expires' => '{1} El enlace vence en :hours hora.|[2,*] El enlace vence en :hours horas.',
        'expired' => 'Si el enlace ya venció, entre a :url y use «¿Olvidó su contraseña?».',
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
    'status_changed' => [
        'subject' => 'Su solicitud ha cambiado de estado: :status - :name',
        'title' => 'Cambio de estado de su solicitud',
        'intro' => 'Su solicitud de :type para :name, identificado con :identification, ahora está en estado: :status.',
        'comment' => 'Comentarios',
        'reject_reason' => 'Motivo del rechazo',
        'intensified_reason' => 'Motivo de la intensificación',
        'requested_docs' => 'Documentos adicionales solicitados',
        'upload_hint' => 'Puede adjuntarlos desde la plataforma, con la opción «Adjuntar documentos DDI» de su solicitud.',
        'date' => 'Fecha de modificación',
        'action' => 'Ver mis solicitudes',
    ],
    'result' => [
        'subject' => 'Resultado de solicitud de: :type - :name',
        'title' => 'Resultado de su solicitud',
        'intro' => 'Finalizó la :type de :name, identificado con :identification.',
        'result' => 'Concepto',
        'pep' => '¿Es PEP?',
        'attachment' => 'Adjuntamos el concepto en PDF. Los informes están disponibles en la plataforma.',
        'action' => 'Ver informes',
    ],
    'ddi_uploaded' => [
        'subject' => 'El cliente adjuntó documentos adicionales (DDI) - :name',
        'title' => 'Documentos adicionales recibidos',
        'intro' => 'El cliente adjuntó los documentos adicionales que se le pidieron para la debida diligencia intensificada.',
        'requested' => 'Documentos solicitados',
    ],
];
