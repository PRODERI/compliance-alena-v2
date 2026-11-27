<?php

/*
 * Textos del módulo de soporte (v1 los tenía como constantes en TicketDetail del cliente y del equipo).
 */
return [
    // Bitácora completa que ve el equipo.
    'events' => [
        'created' => 'Ticket creado',
        'assigned' => 'Asignado',
        'unassigned' => 'Liberado',
        'status_changed' => 'Cambio de estado',
        'priority_changed' => 'Cambio de prioridad',
        'replied' => 'Respuesta',
        'internal_note' => 'Nota interna',
        'resolved' => 'Resuelto',
        'reopened' => 'Reabierto',
        'closed' => 'Cerrado',
        'rated' => 'Calificación',
        'escalated' => 'Escalado',
        'reminder_sent' => 'Recordatorio de cierre enviado',
        'permission_removed' => 'Permiso retirado',
    ],

    // Lo que ve quien abrió el ticket (sin notas internas ni movimientos del equipo).
    'client_events' => [
        'created' => 'Ticket creado',
        'assigned' => 'Un agente tomó tu ticket',
        'status_changed' => 'Cambio de estado',
        'priority_changed' => 'Se definió la prioridad',
        'resolved' => 'Marcado como resuelto',
        'reopened' => 'Ticket reabierto',
        'closed' => 'Ticket cerrado',
        'rated' => 'Calificaste la atención',
    ],

    'system' => 'Sistema',
    'team' => 'Soporte',
    'you' => 'Tú',
    'initial_request' => 'Solicitud inicial',
    'internal_note' => 'Nota interna',
    'history' => 'Historial',
    'summary' => [
        'category' => 'Categoría',
        'created' => 'Creado',
        'requester' => 'Solicitante',
        'client' => 'Cliente',
        'agent' => 'Agente',
        'unassigned' => 'Sin asignar',
        'related' => 'Relacionado con',
        'rating' => 'Calificación',
        'priority' => 'Prioridad',
        'no_priority' => 'sin definir',
    ],
    'closed_notice' => 'Este ticket está cerrado. Si necesitas algo más, crea un ticket nuevo relacionado.',
    'resolved_notice' => 'El ticket está resuelto. Si respondes antes del :date se reabrirá; después se cerrará.',
    'hourly_tickets' => 'Alcanzaste el límite de :limit tickets por hora. Intenta de nuevo más tarde.',
    'hourly_replies' => 'Alcanzaste el límite de :limit respuestas por hora. Intenta de nuevo más tarde.',
    'not_allowed' => 'No tienes permiso para hacer esto en este ticket.',
];
