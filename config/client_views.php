<?php

/*
 * Vistas de datos por cliente (D10, P12). Reproducen el contrato de v1: mismas 45 columnas, mismo orden.
 *
 * Las dos fechas describen cómo v1 llenaba columnas que v2 ya no tiene (medido en la copia de producción del
 * 2026-11-28, 4.846 solicitudes, sin excepciones). Se guardan en UTC, como las fechas de la base.
 */
return [
    // Desde esta fecha de cierre (date_end_service), v1 marcaba la solicitud como "Por facturar".
    'billing_status_since' => env('CLIENT_VIEWS_BILLING_STATUS_SINCE', '2026-04-29 08:18:04'),

    // Antes de esta fecha de creación, v1 guardaba '' (y no NULL) en las columnas de proveedor y facturación,
    // en el concepto y en los JSON vacíos ({} en vez de []).
    'legacy_blank_until' => env('CLIENT_VIEWS_LEGACY_BLANK_UNTIL', '2026-04-25 00:00:00'),

    // Sincronizar las vistas al terminar cada `migrate` (solo MySQL).
    'sync_after_migrate' => (bool) env('CLIENT_VIEWS_SYNC_AFTER_MIGRATE', true),
];
