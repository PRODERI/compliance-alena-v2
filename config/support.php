<?php

/*
 * Parámetros del módulo de soporte que no se editan desde la pantalla de configuración (esos viven en
 * support_settings: SLA, reapertura, recordatorios, adjuntos). En v1 estaban duplicados como constantes
 * en varios componentes (Dashboard, TicketInbox, TicketDetail…).
 */
return [
    // Comandos programados de soporte (cierres, recordatorios, escalamientos). Apagar mientras v1 siga corriéndolos.
    'scheduler_enabled' => (bool) env('SUPPORT_SCHEDULER_ENABLED', true),

    // Disco de los adjuntos de tickets.
    'attachments_disk' => env('SUPPORT_ATTACHMENTS_DISK', 'local'),

    // Tope que puede configurarse para el tamaño de un adjunto (MB).
    'max_attachment_mb' => (int) env('SUPPORT_MAX_ATTACHMENT_MB', 50),

    // "Por vencer": SLA que vence en menos de estas horas.
    'soon_hours' => (int) env('SUPPORT_SOON_HOURS', 4),

    // "Por cerrar": tickets resueltos que se cierran solos en menos de estas horas.
    'closing_hours' => (int) env('SUPPORT_CLOSING_HOURS', 24),

    // Límites por usuario y hora (anti-abuso).
    'hourly_ticket_limit' => (int) env('SUPPORT_HOURLY_TICKET_LIMIT', 10),
    'hourly_reply_limit' => (int) env('SUPPORT_HOURLY_REPLY_LIMIT', 30),
];
