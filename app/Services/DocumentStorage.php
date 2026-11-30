<?php

namespace App\Services;

use App\Models\ServiceRequestDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Archivos de las solicitudes (v1: StorageService, sin SharePoint). Se guardan en el disco configurado con
 * la misma estructura de carpetas de v1, y se descargan por un enlace firmado y con autorización.
 * Un informe entregado como enlace (v1: "Link del informe") se guarda con disk = 'url'.
 */
class DocumentStorage
{
    public const URL_DISK = 'url';

    /** Tipos que se muestran en el navegador al "Abrir"; los demás (Word, etc.) siempre se descargan. */
    public const INLINE_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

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

    /** Enlace firmado para descargar el documento o, con $inline, para verlo en el navegador. */
    public function signedUrl(ServiceRequestDocument $document, bool $inline = false): string
    {
        return URL::temporarySignedRoute(
            'documents.show',
            now()->addMinutes((int) config('compliance.documents.link_minutes')),
            ['document' => $document, ...($inline ? ['ver' => 1] : [])],
        );
    }

    /**
     * Descarga desde su disco o, si no está ahí, desde los discos de respaldo (como v1). Con $inline, un PDF o
     * una imagen se muestra en el navegador; cualquier otro tipo se descarga igual.
     */
    public function download(ServiceRequestDocument $document, bool $inline = false): Response
    {
        if ($document->disk === self::URL_DISK) {
            abort_unless(in_array(parse_url($document->path, PHP_URL_SCHEME), ['http', 'https'], true), 404);

            return new RedirectResponse($document->path);
        }

        $disk = $this->locate($document) ?? abort(404, 'No se encontró el archivo solicitado.');
        $name = $document->original_name ?: basename($document->path);
        $headers = ['X-Content-Type-Options' => 'nosniff'];

        if ($inline && in_array(Storage::disk($disk)->mimeType($document->path), self::INLINE_TYPES, true)) {
            return Storage::disk($disk)->response($document->path, $name, $headers);
        }

        return Storage::disk($disk)->download($document->path, $name, $headers);
    }

    public function contents(ServiceRequestDocument $document): ?string
    {
        $disk = $document->disk === self::URL_DISK ? null : $this->locate($document);

        return $disk ? Storage::disk($disk)->get($document->path) : null;
    }

    private function locate(ServiceRequestDocument $document): ?string
    {
        $disks = array_unique([$document->disk, ...(array) config('compliance.documents.fallback_disks')]);

        foreach ($disks as $disk) {
            if (array_key_exists($disk, (array) config('filesystems.disks')) && Storage::disk($disk)->exists($document->path)) {
                return $disk;
            }
        }

        return null;
    }
}
