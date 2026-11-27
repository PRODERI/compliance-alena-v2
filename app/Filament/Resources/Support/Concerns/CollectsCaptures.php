<?php

namespace App\Filament\Resources\Support\Concerns;

use Illuminate\Http\UploadedFile;

/**
 * Capturas de pantalla, grabaciones y fotos de la cámara que se adjuntan a un ticket o a una respuesta
 * (v1: CreateTicket::$captures). Las sube el navegador con $wire.uploadMultiple('captures', …) desde
 * resources/views/filament/support/capture-tools.blade.php; TicketAttachmentService las valida como
 * cualquier adjunto (tipo real, tamaño y cantidad).
 */
trait CollectsCaptures
{
    /** @var array<int, mixed> */
    public array $captures = [];

    public function removeCapture(int $index): void
    {
        unset($this->captures[$index]);
        $this->captures = array_values($this->captures);
    }

    /** @return list<UploadedFile> */
    public function pullCaptures(): array
    {
        $files = array_values(array_filter($this->captures, fn ($file) => $file instanceof UploadedFile));
        $this->captures = [];

        return $files;
    }
}
