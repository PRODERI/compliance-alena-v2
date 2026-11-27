<?php

/*
 * Textos de ayuda de la interfaz: cortos, en palabras sencillas, para que cualquier persona entienda qué
 * hace cada pantalla sin conocer la plataforma.
 */
return [
    'semaforo' => [
        'green' => 'Sin alertas',
        'yellow' => 'En revisión',
        'red' => 'Con alertas',
        'green_help' => 'No encontramos riesgos. Puedes seguir adelante.',
        'yellow_help' => 'La estamos revisando o tiene observaciones. Te avisamos por correo.',
        'red_help' => 'Encontramos algo. Lee el informe antes de decidir.',
    ],

    'auth' => [
        'tagline' => 'Conoce con quién haces negocios.',
        'intro' => 'Pide debidas diligencias, firma actas y recibe ayuda del equipo de cumplimiento, todo en un solo lugar.',
        'legend_green' => 'Verde: sin alertas, puedes seguir.',
        'legend_yellow' => 'Amarillo: lo estamos revisando.',
        'legend_red' => 'Rojo: hay algo que debes mirar.',
        'footer' => 'Alena Compliance · Debida diligencia, actas y soporte',
        'login_heading' => 'Hola, qué bueno verte',
        'login_subheading' => 'Entra con el correo y la contraseña que te dio tu empresa.',
        'login_help' => '¿No tienes usuario? Pídele a la persona encargada de cumplimiento en tu empresa que te cree uno.',
        'request_heading' => '¿Olvidaste tu contraseña?',
        'request_subheading' => 'No pasa nada. Escribe tu correo y te enviamos un enlace para que elijas una contraseña nueva.',
        'request_help' => 'Abre tu correo y toca el botón del mensaje. El enlace sirve por :hours horas. Si no lo ves, revisa la carpeta de spam o correo no deseado.',
        'reset_heading' => 'Elige tu contraseña nueva',
        'reset_subheading' => 'Que sea fácil de recordar para ti y difícil de adivinar para otros. No la compartas con nadie.',
        'reset_rules' => 'Debe tener al menos :min caracteres, con letras y números.',
    ],

    'dashboard' => [
        'greeting' => 'Hola, :name. ¿Qué quieres hacer hoy?',
        'subheading' => 'Elige una opción. Si tienes dudas, en Soporte te ayudamos.',
        'semaforo_heading' => 'Tu semáforo de este mes',
        'semaforo_description' => 'Solicitudes de este mes según su resultado.',
    ],

    'actions' => [
        'new_request' => ['Consultar a alguien', 'Pide una debida diligencia de una persona o empresa antes de hacer negocios.'],
        'my_requests' => ['Ver mis resultados', 'Revisa cómo van tus solicitudes y descarga los informes listos.'],
        'unattended' => ['Atender solicitudes', 'Toma las solicitudes que nadie ha asignado todavía.'],
        'meetings' => ['Actas de reunión', 'Escribe un acta y envíala a firmar por correo.'],
        'support' => ['Pedir ayuda', '¿Algo no funciona o tienes una duda? Escríbele a soporte.'],
        'support_inbox' => ['Atender soporte', 'Responde los tickets que llegan al equipo.'],
        'reports' => ['Generar informes', 'Descarga en Excel las solicitudes que necesitas.'],
    ],

    // Pasos de "Nueva solicitud".
    'steps' => [
        'who' => [
            'label' => '¿A quién?',
            'description' => 'Persona o empresa',
            'help_title' => '¿Para qué sirve esto?',
            'help' => 'Revisamos si la persona o empresa aparece en listas de riesgo, noticias negativas o procesos legales antes de que hagas negocios con ella. Normalmente tarda uno o dos días hábiles.',
        ],
        'documents' => [
            'label' => 'Documentos',
            'description' => 'Sube lo que pedimos',
            'help_title' => '¿Por qué pedimos documentos?',
            'help' => 'Con ellos confirmamos que la persona o empresa es quien dice ser. Puedes subir PDF o fotos claras; evita fotos borrosas o con reflejos.',
        ],
        'review' => [
            'label' => 'Revisar y enviar',
            'description' => 'Último paso',
            'help_title' => '¿Qué pasa al enviar?',
            'help' => 'La solicitud aparece en amarillo, “En revisión”. Cuando terminemos cambia a verde o rojo y te avisamos por correo para que descargues el informe.',
            'summary' => 'Resumen',
            'service' => 'Servicio: :value',
            'evaluated' => 'A quién: :value',
            'document' => 'Documento: :value',
            'counterparty' => 'Relación: :value',
        ],
    ],

    // Clientes.
    'companies' => [
        'view_users' => 'Ver usuarios',
        'users_title' => 'Usuarios de :name',
        'users_help' => 'Personas de este cliente que pueden entrar a la plataforma. Para cambiar los datos de la empresa usa “Editar datos del cliente”.',
        'edit' => 'Editar datos del cliente',
        'active' => 'Activo',
        'inactive' => 'Inactivo',
        'empty' => 'Este cliente aún no tiene usuarios',
        'empty_help' => 'Crea el primero con “Nuevo usuario”. Le llegará un correo para elegir su contraseña.',
    ],

    // Una línea debajo del título de cada pantalla.
    'pages' => [
        'service_requests' => 'Aquí ves todas las consultas que pediste. Cuando una diga “Realizada”, ya puedes descargar el informe.',
        'create_service_request' => 'Completa los pasos. En cada uno te explicamos qué necesitamos y por qué.',
        'unattended' => 'Solicitudes que nadie ha tomado. Empieza por las más antiguas.',
        'in_process' => 'Solicitudes que estás atendiendo. Cuando termines, emite el concepto.',
        'finished' => 'Solicitudes cerradas. Puedes ver el informe y el concepto de cada una.',
        'history' => 'Todo lo que le ha pasado a cada solicitud, en orden.',
        'meetings' => 'Escribe lo que se habló en la reunión y envíalo a los asistentes para que lo firmen desde su correo.',
        'my_tickets' => '¿Algo no funciona o tienes una duda? Crea un ticket y el equipo de soporte te responde.',
        'support_inbox' => 'Empieza por los que tienen el tiempo de respuesta en rojo.',
        'statistics' => 'Cuántas consultas se hicieron y qué se encontró. Cambia el periodo con los filtros.',
        'reports' => 'Filtra las solicitudes que necesitas y descárgalas en Excel.',
        'users' => 'Crea cuentas, cambia roles y desactiva a quien ya no trabaja con ustedes. Al crear un usuario le llega un correo para que elija su contraseña.',
        'companies' => 'Empresas que piden consultas, con sus servicios contratados y tarifas.',
        'roles' => 'Qué puede ver y hacer cada tipo de usuario.',
        'catalogs' => 'Las opciones de los formularios: resultados, tipos de documento y demás listas.',
        'counterparty_types' => 'Qué documentos se piden según la relación con la empresa: proveedor, cliente, empleado…',
    ],
];
