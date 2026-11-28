<?php

use App\Models\Company;
use App\Models\MeetingDocument;
use App\Models\Profile;
use App\Models\ServiceRequest;
use App\Models\User;

/*
 * Migración de datos desde la base de v1 (P7). Se usa solo durante el corte; se borra con App\Legacy.
 */
return [
    // Conexión de solo lectura a una COPIA de la base de v1 (config/database.php → connections.legacy).
    'connection' => 'legacy',

    // Filas por lote.
    'chunk' => (int) env('LEGACY_CHUNK', 500),

    /*
     * Zona horaria de las columnas DATETIME de v1. Las TIMESTAMP de MySQL ya vienen en UTC, pero las DATETIME
     * guardan la hora local del servidor de v1 tal cual (hallado en el ensayo: date_end_service se concentra
     * entre 8:00 y 17:00 y en un tercio de las solicitudes quedaba "antes" de su creación). v2 guarda todo en
     * UTC, así que esas columnas se convierten al importar.
     */
    'local_timezone' => env('LEGACY_LOCAL_TIMEZONE', 'America/Bogota'),

    // Disco donde están los archivos de v1 (mismo bucket y mismas rutas; no se copian archivos).
    'documents_disk' => env('LEGACY_DOCUMENTS_DISK', env('COMPLIANCE_DOCUMENTS_DISK', env('FILESYSTEM_DISK', 'local'))),

    // Disco donde una persona dejó los adjuntos de soporte de v1 (en v1 viven en su disco local). Vacío: se conserva el de v1.
    'support_attachments_disk' => env('LEGACY_SUPPORT_ATTACHMENTS_DISK'),

    /*
     * Contrapartes de v1 que no coinciden con el catálogo ni sin distinguir mayúsculas (hallazgo H7).
     * Lo que no esté aquí ni en el catálogo queda como "Otros" con el texto original en counterparty_detail.
     */
    'counterparty_aliases' => [
        'asesores externos' => 'Asesor Externo',
        'otro' => 'Otros',
    ],

    'counterparty_fallback' => 'Otros',

    // Clases de v1 en activity_log (subject_type / causer_type) → clases de v2.
    'model_map' => [
        'App\\Models\\User' => User::class,
        'App\\Models\\ProfileModel' => Profile::class,
        'App\\Models\\CompaniesModel' => Company::class,
        'App\\Models\\ServiceRequestModel' => ServiceRequest::class,
        'App\\Models\\MettingDocument\\MettingDocument' => MeetingDocument::class,
    ],
];
