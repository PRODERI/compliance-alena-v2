<?php

namespace App\Services;

use App\Enums\Catalog;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/**
 * Concepto de debida diligencia en PDF (v1: ConceptPdfService). Lo firma el oficial de cumplimiento que la
 * empresa del cliente tiene como firmante (Clientes → Oficiales de cumplimiento); si no tiene o el oficial no
 * cargó su firma, el operador que cerró la solicitud, como en v1. Texto y color por resultado salen del
 * catálogo de resultados; la fecha es la del cierre (v1 usaba la de la descarga).
 */
class ConceptPdf
{
    public function render(ServiceRequest $request): string
    {
        $request->loadMissing(['operator.profile', 'user.company.conceptSigner.profile']);
        [$signer, $signature] = $this->signer($request);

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
            'operator' => $signer,
            'signature' => $signature,
            'logo' => is_file($logo = public_path((string) config('mail-branding.header_logo'))) ? $logo : null,
            'colors' => config('branding.colors'),
            'generatedAt' => now()->timezone(config('compliance.display_timezone'))->format('d/m/Y h:i A'),
        ])->setPaper('A4')->setOption(['defaultFont' => 'dejavu sans', 'dpi' => 96])->output();
    }

    public function fileName(ServiceRequest $request): string
    {
        return "Concepto_{$request->code}.pdf";
    }

    /**
     * Quién firma y su firma: el oficial firmante de la empresa (activo y con firma cargada) o, si no, el operador.
     *
     * @return array{0: User|null, 1: string|null}
     */
    private function signer(ServiceRequest $request): array
    {
        $officer = $request->user?->company?->conceptSigner;

        if ($officer?->is_active && ($signature = $this->signature($officer)) !== null) {
            return [$officer, $signature];
        }

        return [$request->operator, $request->operator ? $this->signature($request->operator) : null];
    }

    /** Firma del perfil en base64 (data URI), si está cargada. */
    private function signature(User $user): ?string
    {
        $path = $user->profile?->signature_path;
        $disk = Storage::disk(config('compliance.signatures.disk'));

        if (! $path || ! $disk->exists($path)) {
            return null;
        }

        return 'data:'.$disk->mimeType($path).';base64,'.base64_encode((string) $disk->get($path));
    }
}
