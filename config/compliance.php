<?php

return [
    // Zona horaria para mostrar fechas (se guardan en UTC, como en producción).
    'display_timezone' => env('COMPLIANCE_DISPLAY_TIMEZONE', 'America/Bogota'),

    /*
     * Formato aceptado para el celular de los usuarios (v1: 10 dígitos con indicativo opcional).
     */
    'mobile_pattern' => env('COMPLIANCE_MOBILE_PATTERN', '/^(\+\d{1,3}[- ]?)?\d{10}$/'),

    /*
     * Solicitudes de debida diligencia.
     */
    'requests' => [
        // Prefijo del código único de cada solicitud (v1: uniqid('OSR')).
        'code_prefix' => env('COMPLIANCE_REQUEST_CODE_PREFIX', 'OSR'),
        // Vigencia del concepto desde su emisión (cierre de la solicitud): "Próximo a vencer" desde warning_months y
        // "Vencido" desde months. La usan el PDF, la página /verificar y la columna Vigencia.
        'validity_months' => (int) env('COMPLIANCE_VALIDITY_MONTHS', 12),
        'validity_warning_months' => (int) env('COMPLIANCE_VALIDITY_WARNING_MONTHS', 9),
    ],

    /*
     * Documentos de las solicitudes. Mismo bucket y misma estructura de carpetas que v1.
     * Variables de la ruta: {company}, {year}, {month}, {identification}.
     */
    'documents' => [
        'disk' => env('COMPLIANCE_DOCUMENTS_DISK', env('FILESYSTEM_DISK', 'local')),
        // Discos donde buscar un archivo que no esté en el suyo (v1 buscaba en local y en s3).
        'fallback_disks' => array_filter(explode(',', (string) env('COMPLIANCE_DOCUMENTS_FALLBACK_DISKS', 'local,s3'))),
        'path' => env('COMPLIANCE_DOCUMENTS_PATH', 'CONSULTORES/{company}/{year}/{month}/{identification}/Formatos'),
        'max_size_kb' => (int) env('COMPLIANCE_DOCUMENTS_MAX_KB', 20000),
        'accepted_types' => [
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.ms-powerpoint',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'image/jpeg',
            'image/png',
            'application/zip',
            'application/x-zip-compressed',
            'application/x-rar-compressed',
            'application/vnd.rar',
        ],
        // Minutos de validez de los enlaces firmados de descarga.
        'link_minutes' => (int) env('COMPLIANCE_DOCUMENTS_LINK_MINUTES', 30),
    ],

    /*
     * Concepto de debida diligencia en PDF. El texto por resultado y su color están en el catálogo de
     * resultados (settings.concept_text / concept_color); los textos fijos, en lang/es/concept.php.
     */
    'concept' => [
        'consult_prefix' => env('COMPLIANCE_CONCEPT_CONSULT_PREFIX') ?: '#C',
        // Prefijo del código de verificación del concepto (AC-XXXX-XXXX).
        'verification_prefix' => env('COMPLIANCE_CONCEPT_VERIFICATION_PREFIX') ?: 'AC',
    ],

    /*
     * Recordatorio al cliente cuando una solicitud pasó a Intensificada, se le pidieron documentos y no los ha
     * cargado: el primero a las `first_after_hours` de intensificarse, luego cada `repeat_every_hours`, hasta
     * `max` recordatorios. Se detiene en cuanto carga los documentos.
     */
    'ddi_reminders' => [
        'first_after_hours' => (int) env('DDI_REMINDER_FIRST_AFTER_HOURS', 24),
        'repeat_every_hours' => (int) env('DDI_REMINDER_REPEAT_EVERY_HOURS', 24),
        'max' => (int) env('DDI_REMINDER_MAX', 3),
    ],

    /*
     * Recordatorio al cliente mientras su solicitud siga rechazada: el primero a las `first_after_hours` del
     * rechazo, luego cada `repeat_every_hours`, hasta que la corrija o la cancele. `max` limita la cantidad
     * (0 = sin límite). Las rechazadas que vienen de v1 no tienen fecha de rechazo y no reciben recordatorios.
     */
    'rejection_reminders' => [
        'first_after_hours' => (int) env('REJECTION_REMINDER_FIRST_AFTER_HOURS', 24),
        'repeat_every_hours' => (int) env('REJECTION_REMINDER_REPEAT_EVERY_HOURS', 24),
        'max' => (int) env('REJECTION_REMINDER_MAX', 0),
    ],

    /*
     * Actas de reunión.
     */
    'meetings' => [
        // Prefijo del código del acta (v1: uniqid('AR')).
        'code_prefix' => env('COMPLIANCE_MEETING_CODE_PREFIX', 'AR'),
        // Días de validez del enlace de firma enviado por correo (v1: 30).
        'signature_link_days' => (int) env('COMPLIANCE_MEETING_SIGNATURE_DAYS', 30),
        // Al responder el último asistente, el acta firmada se envía sola a todos. El botón "Enviar acta
        // firmada" sigue disponible para reenviarla.
        'auto_send_signed' => (bool) env('COMPLIANCE_MEETING_AUTO_SEND_SIGNED', true),
        'evidences' => [
            'disk' => env('COMPLIANCE_MEETING_EVIDENCES_DISK', 's3'),
            'directory' => 'metting-documents/{code}/evidences',
            'max_files' => (int) env('COMPLIANCE_MEETING_EVIDENCES_MAX', 10),
            'max_size_kb' => (int) env('COMPLIANCE_MEETING_EVIDENCES_MAX_KB', 5120),
            // Tipos permitidos: fotos (se ven dentro del acta en PDF) y documentos (se listan por nombre).
            'accepted_types' => [
                'image/jpeg', 'image/png', 'image/webp',
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ],
        ],
    ],

    /*
     * Disco y carpeta donde se guarda la imagen de firma del perfil (usada en el concepto PDF).
     */
    'signatures' => [
        'disk' => env('COMPLIANCE_SIGNATURES_DISK', 'public'),
        'directory' => env('COMPLIANCE_SIGNATURES_DIRECTORY', 'signatures'),
    ],

    // Enlaces de v1 que ya salieron en correos (§5.4 del plan). Funcionan hasta esta fecha (90 días tras el
    // corte); después responden "enlace vencido". Vacío: no vencen.
    'legacy_links_until' => env('COMPLIANCE_LEGACY_LINKS_UNTIL'),
];
