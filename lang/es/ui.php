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

    'unattended_tabs' => [
        'pending' => 'Pendientes',
        'rejected' => 'Rechazadas',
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

    // Capturas para soporte.
    'capture' => [
        'help' => 'Muéstranos el problema: captura la pantalla, graba un video corto o usa la cámara del celular.',
        'screenshot' => 'Capturar pantalla',
        'record' => 'Grabar video (máx. 1 min)',
        'camera' => 'Usar la cámara',
        'recording' => 'Grabando',
        'stop' => 'Detener',
        'processing' => 'Adjuntando…',
        'attached' => 'Capturas adjuntas',
        'remove' => 'Quitar',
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

    // Catálogos: una pestaña por lista.
    'catalogs' => [
        'tabs' => [
            'service_types' => 'Servicios',
            'results' => 'Resultados',
            'person_types' => 'Tipos de persona',
            'document_types' => 'Documentos de identidad',
            'company_identification_types' => 'Identificación de empresas',
            'document_kinds' => 'Archivos del cliente',
            'member_roles' => 'Miembros adicionales',
            'meeting_modalities' => 'Modalidades de acta',
            'meeting_assistant_types' => 'Asistentes a actas',
        ],
        'help' => [
            'service_types' => 'Los servicios que un cliente puede pedir, como Debida Diligencia o Debida Diligencia Intensificada.',
            'results' => 'Lo que puede concluir una consulta (por ejemplo Favorable o Desfavorable) y el color con que se muestra.',
            'person_types' => 'Si a quien se consulta es una persona natural o una empresa.',
            'document_types' => 'Los documentos con que se identifica a la persona consultada (cédula, pasaporte…) y cuántos dígitos deben tener.',
            'company_identification_types' => 'Cómo se identifica una empresa cliente: NIT u otro documento.',
            'document_kinds' => 'Los archivos que el cliente puede adjuntar a una solicitud.',
            'member_roles' => 'Los cargos de las personas adicionales que se consultan junto a una empresa (socios, representantes…).',
            'meeting_modalities' => 'Cómo se hizo la reunión de un acta: presencial, virtual…',
            'meeting_assistant_types' => 'Qué papel tiene cada asistente en un acta.',
        ],
        'add' => 'Agregar a :catalog',
        'add_short' => 'Agregar',
        'empty' => 'Esta lista está vacía',
        'default_badge' => 'Por defecto',
        'unavailable' => 'No disponible',
        'advanced' => 'Opciones avanzadas',
        'advanced_help' => 'Normalmente no hace falta tocarlas.',
        'fields' => [
            'label' => 'Nombre',
            'label_help' => 'Así lo verán los usuarios en los formularios.',
            'color' => 'Color',
            'sort_order' => 'Posición',
            'sort_order_help' => 'Los números más bajos salen primero. También puedes reordenar las filas desde la lista.',
            'is_active' => 'Disponible',
            'is_active_help' => 'Apágalo para dejar de ofrecerlo. Lo ya guardado no cambia.',
            'is_default' => 'Elegido por defecto',
            'is_default_help' => 'Aparece ya seleccionado en los formularios. Solo uno por lista.',
            'state' => 'Estado',
            'value' => 'Código interno',
            'value_help' => 'Es lo que se guarda en cada registro. Se llena solo con el nombre y no se puede cambiar después.',
            'settings' => 'Reglas',
            'settings_key' => 'Regla',
            'settings_value' => 'Valor',
            'settings_help' => 'Por ejemplo min_length, max_length o numeric para los documentos de identidad.',
        ],
        'colors' => [
            'none' => 'Sin color',
            'gray' => 'Gris',
            'primary' => 'Color de la marca',
            'info' => 'Azul',
            'success' => 'Verde',
            'warning' => 'Amarillo',
            'danger' => 'Rojo',
        ],
    ],

    // Perfil propio.
    'profile' => [
        'personal' => 'Tus datos',
        'personal_help' => 'Así te verán los demás en la plataforma.',
        'email' => 'Correo para entrar',
        'email_help' => 'Es tu usuario para iniciar sesión. Si necesitas cambiarlo, pídeselo a quien administra los usuarios.',
        'contact' => 'Contacto',
        'contact_help' => 'Para que el equipo sepa cómo ubicarte.',
        'password' => 'Contraseña',
        'password_help' => 'Déjala en blanco si no la quieres cambiar.',
        'mfa' => 'Verificación en dos pasos',
        'mfa_help' => 'Además de la contraseña, al entrar te pedirá un código de una app en tu celular. Recomendado.',
    ],

    // Ventana de informes de una solicitud.
    'reports_modal' => [
        'result' => 'Resultado de la consulta',
        'evaluated' => 'Persona o empresa consultada',
        'service' => 'Servicio',
        'pep_yes' => 'Es PEP (persona expuesta políticamente)',
        'pep_no' => 'No es PEP',
        'pending' => 'Aún sin resultado',
        'observations' => 'Observaciones del analista',
        'documents' => 'Documentos para descargar',
        'documents_help' => 'Se abren en una pestaña nueva. Los enlaces vencen por seguridad: si uno no abre, vuelve a abrir esta ventana.',
        'no_documents' => 'Todavía no hay documentos. Te avisaremos por correo cuando estén listos.',
        'download' => 'Descargar',
        'concept_pdf' => 'Concepto de debida diligencia (PDF)',
        'kinds' => [
            'concept_pdf' => 'Resumen del resultado, listo para imprimir o archivar.',
            'result_document' => 'Informe completo con lo que se revisó en la consulta.',
            'concept_document' => 'Concepto emitido sobre la consulta.',
            'other' => 'Documento de la solicitud.',
        ],
        'close' => 'Cerrar',
    ],

    // Ventana de información de una solicitud.
    'info_modal' => [
        'evaluated' => 'Persona o empresa consultada',
        'status' => 'Estado',
        'service' => 'Servicio',
        'requested' => 'Solicitada',
        'counterparty' => 'Relación',
        'contact' => 'Datos de contacto',
        'workstation' => 'Cargo',
        'city' => 'Ciudad',
        'phone' => 'Teléfono',
        'address' => 'Dirección',
        'members' => 'Miembros adicionales',
        'comments' => 'Comentarios',
        'customer_comment' => 'Del cliente',
        'operator_comment' => 'Del analista',
        'ddi_docs' => 'Documentos adicionales pedidos (DDI)',
        'none' => 'Sin comentarios.',
        'documents' => 'Documentos que cargó el cliente',
        'no_documents' => 'El cliente no adjuntó documentos.',
        'open' => 'Abrir',
    ],

    // Seguimiento de una solicitud.
    'tracking' => [
        'action' => 'Seguimiento',
        'heading' => 'Seguimiento de :code · :name',
        'steps' => [
            'received' => 'Recibida',
            'analysis' => 'En análisis',
            'intensified' => 'En análisis intensificado',
            'done' => 'Lista',
        ],
        'now' => 'Aquí va',
        'status_help' => [
            '1' => 'Recibimos tu solicitud. En breve un analista la tomará.',
            '2' => 'Un analista está revisando la información. Te avisaremos por correo cuando esté lista.',
            '3' => 'La consulta terminó. Puedes ver el resultado y descargar los documentos en "Informes".',
            'stopped' => 'Esta solicitud no siguió adelante. Abajo puedes ver el motivo, si se registró.',
        ],
        'history' => 'Lo que ha pasado',
        'empty' => 'Todavía no hay movimientos registrados.',
        'approx' => 'Aprox.',
        'team' => 'Equipo de análisis',
    ],

    // Explicación de cada bloque de los formularios.
    'forms' => [
        'company' => 'Cómo se identifica la empresa y cómo contactarla.',
        'company_terms' => 'Lo acordado para facturar y pagar.',
        'user' => 'Quién es, con qué correo entra y qué puede hacer según su rol.',
        'user_contact' => 'Para que el equipo sepa cómo ubicarlo.',
        'counterparty' => 'El nombre que ven los clientes y la clave que se guarda.',
        'meeting' => 'Cuándo fue, con qué cliente y cómo se hizo.',
        'meeting_content' => 'Lo que se habló y lo que se acordó.',
        'evidences' => 'Evidencias y documentos',
        'evidences_help' => 'Fotos, PDF, Word o Excel. Hasta :files archivos de máximo :mb MB cada uno. Las fotos se ven dentro del acta en PDF; los demás documentos se listan por su nombre.',
        'role' => 'El nombre del rol y si se asigna a usuarios de clientes.',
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
        'users_staff' => 'El equipo interno: crea cuentas, cambia roles y desactiva a quien ya no trabaja aquí. Los usuarios de cada cliente están en Clientes → Ver usuarios.',
        'companies' => 'Empresas que piden consultas, con sus servicios contratados y tarifas.',
        'roles' => 'Qué puede ver y hacer cada tipo de usuario.',
        'counterparty_types' => 'Qué documentos se piden según la relación con la empresa: proveedor, cliente, empleado…',
    ],
];
