<?php

namespace App\Services;

use App\Models\ServiceRequestDocument;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Archivos de las solicitudes (v1: StorageService, sin SharePoint). Se guardan en el disco configurado con
 * la misma estructura de carpetas de v1, y se descargan por un enlace firmado y con autorización.
 */
class DocumentStorage
{
    public function disk(): string
    {
        return (string) config('compliance.documents.disk');
    }

    /** Carpeta de los documentos de una solicitud, según la plantilla de config/compliance.php. */
    public function directory(string $company, string $identification): string
    {
        $clean = fn (string $value) => trim(str_replace(['/', '\\', '..'], '-', $value)) ?: 'SIN-DATO';

        return strtr((string) config('compliance.documents.path'), [
            '{company}' => $clean($company),
            '{year}' => now()->format('Y'),
            '{month}' => now()->format('m'),
            '{identification}' => $clean($identification),
        ]);
    }

    public function signedUrl(ServiceRequestDocument $document): string
    {
        return URL::temporarySignedRoute(
            'documents.show',
            now()->addMinutes((int) config('compliance.documents.link_minutes')),
            ['document' => $document],
        );
    }

    /** Descarga desde su disco o, si no está ahí, desde los discos de respaldo (como v1). */
    public function download(ServiceRequestDocument $document): StreamedResponse
    {
        $disks = array_unique([$document->disk, ...(array) config('compliance.documents.fallback_disks')]);

        foreach ($disks as $disk) {
            if (array_key_exists($disk, (array) config('filesystems.disks')) && Storage::disk($disk)->exists($document->path)) {
                return Storage::disk($disk)->download($document->path, $document->original_name ?: basename($document->path));
            }
        }

        abort(404, 'No se encontró el archivo solicitado.');
    }
}
