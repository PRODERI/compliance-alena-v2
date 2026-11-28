<?php

namespace App\Services;

use App\Enums\Catalog;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/**
 * Concepto de debida diligencia en PDF (v1: ConceptPdfService), firmado con la imagen del perfil del
 * operador. Texto y color por resultado salen del catálogo de resultados; la fecha es la del cierre
 * (v1 usaba la fecha de la descarga, así que el mismo concepto cambiaba de fecha).
 */
class ConceptPdf
{
    public function render(ServiceRequest $request): string
    {
        $request->loadMissing('operator.profile');

        $result = CatalogItem::item(Catalog::Results, $request->result);
        $date = ($request->date_end_service ?? now())->timezone(config('compliance.display_timezone'))
            ->locale('es')->translatedFormat('d \d\e F \d\e Y');

        return Pdf::loadView('pdf.concept', [
            'request' => $request,
            'date' => $date,
            'city' => config('compliance.concept.city'),
            'documentType' => CatalogItem::labelFor(Catalog::DocumentTypes, $request->type_document),
            'resultLabel' => $result->label ?? (string) $request->result,
            'resultText' => (string) ($result?->setting('concept_text') ?? ''),
            'resultColor' => (string) ($result?->setting('concept_color') ?? '#000000'),
            'consult' => filled($request->num_consult) ? config('compliance.concept.consult_prefix').trim($request->num_consult) : __('concept.undefined'),
            'operator' => $request->operator,
            'signature' => $this->signature($request),
            'logo' => is_file($logo = public_path((string) config('mail-branding.header_logo'))) ? $logo : null,
            'colors' => config('branding.colors'),
            'generatedAt' => now()->timezone(config('compliance.display_timezone'))->format('d/m/Y h:i A'),
        ])->setPaper('A4')->setOption(['defaultFont' => 'dejavu sans', 'dpi' => 96])->output();
    }

    public function fileName(ServiceRequest $request): string
    {
        return "Concepto_{$request->code}.pdf";
    }

    /** Firma del operador en base64 (data URI), si la cargó en su perfil. */
    private function signature(ServiceRequest $request): ?string
    {
        $path = $request->operator?->profile?->signature_path;
        $disk = Storage::disk(config('compliance.signatures.disk'));

        if (! $path || ! $disk->exists($path)) {
            return null;
        }

        return 'data:'.$disk->mimeType($path).';base64,'.base64_encode((string) $disk->get($path));
    }
}
