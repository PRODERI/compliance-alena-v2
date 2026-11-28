<?php

namespace App\Services\Meetings;

use App\Enums\Permission;
use App\Models\MeetingDocument;
use App\Models\MeetingEvidence;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * PDF del acta (v1: pdf/metting-document-preview y -signed): borrador sin firmas para la solicitud y acta
 * con la tabla de firmas. Logo y nombre según la marca del acta (config/mail-branding.php).
 */
class MeetingPdf
{
    /** @return array{from_address: string, from_name: string, company: string, logo: string} */
    public static function brand(MeetingDocument $meeting): array
    {
        $owner = $meeting->user;
        $key = $owner && $owner->checkPermissionTo(Permission::Acoficum->value) ? 'acoficum' : 'default';

        /** @var array{from_address: string, from_name: string, company: string, logo: string} */
        return config("mail-branding.{$key}");
    }

    public function render(MeetingDocument $meeting, bool $withSignatures): string
    {
        $meeting->loadMissing(['company', 'user', 'assistants', 'evidences']);
        $brand = self::brand($meeting);

        $pdf = Pdf::loadView('pdf.meeting', [
            'meeting' => $meeting,
            'withSignatures' => $withSignatures,
            'brand' => $brand,
            'logo' => is_file(public_path($brand['logo'])) ? public_path($brand['logo']) : null,
            'evidences' => $meeting->evidences->filter(fn (MeetingEvidence $e) => self::isImage($e))->map(fn (MeetingEvidence $e) => $this->image($e))->filter()->values(),
            'attachments' => $meeting->evidences->reject(fn (MeetingEvidence $e) => self::isImage($e))->pluck('original_name')->values(),
            'timezone' => config('compliance.display_timezone'),
        ])->setPaper('a4')->setOption(['defaultFont' => 'dejavu sans']);

        // "Página X de Y" en todas las páginas: se pone después de armar el documento, cuando ya se sabe cuántas
        // páginas tiene (dentro de la plantilla solo salía en la primera y con el total equivocado).
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $text = (string) __('meeting.page');
        $width = $dompdf->getFontMetrics()->getTextWidth(str_replace(['{PAGE_NUM}', '{PAGE_COUNT}'], '0', $text), $font, 7);
        $canvas->page_text(($canvas->get_width() - $width) / 2, $canvas->get_height() - 105, $text, $font, 7, [0.4, 0.45, 0.53]);

        return (string) $dompdf->output();
    }

    public function fileName(MeetingDocument $meeting): string
    {
        return "Acta_{$meeting->code}.pdf";
    }

    /** Solo las fotos se incrustan; PDF, Word y Excel se listan por nombre. */
    private static function isImage(MeetingEvidence $evidence): bool
    {
        return in_array(strtolower(pathinfo($evidence->path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
    }

    /** Foto de evidencia en base64 para incrustarla en el PDF (si no se puede leer, se omite). */
    private function image(MeetingEvidence $evidence): ?string
    {
        try {
            $disk = Storage::disk($evidence->disk);

            return $disk->exists($evidence->path)
                ? 'data:'.$disk->mimeType($evidence->path).';base64,'.base64_encode((string) $disk->get($evidence->path))
                : null;
        } catch (Throwable) {
            return null;
        }
    }
}
