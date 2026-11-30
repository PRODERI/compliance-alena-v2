<?php

namespace App\Services;

use App\Enums\Catalog;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\Concepts\ConceptVerifications;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Concepto de debida diligencia en PDF (v1: ConceptPdfService). Lo firma el oficial de cumplimiento que la
 * empresa del cliente tiene como firmante (Clientes → Oficiales de cumplimiento); si no tiene o el oficial está
 * inactivo, el operador que cerró la solicitud, como en v1. La firma es un recuadro de firma electrónica con los
 * datos del firmante (como en las actas), no una imagen cargada en el perfil. Texto y color por resultado salen del
 * catálogo de resultados; la fecha de verificación es la del cierre. Cada concepto lleva un código de
 * verificación con QR hacia la página pública /verificar.
 */
class ConceptPdf
{
    /** Fondo suave del recuadro del resultado, según el color del semáforo del catálogo. */
    private const BACKGROUNDS = ['success' => '#eef6dc', 'warning' => '#fff4cc', 'danger' => '#fde7e7'];

    public function __construct(private ConceptVerifications $verifications) {}

    public function render(ServiceRequest $request): string
    {
        $request->loadMissing(['operator.profile', 'user.company.conceptSigner.profile']);
        $signer = $this->signer($request);

        $timezone = (string) config('compliance.display_timezone');
        $result = CatalogItem::item(Catalog::Results, $request->result);
        $verification = $this->verifications->current($request);
        $verifyUrl = route('concepts.verify.show', ['code' => $verification->code]);
        $service = CatalogItem::labelFor(Catalog::ServiceTypes, $request->type_service) ?? (string) $request->type_service;
        $counterparty = filled($request->counterparty)
            ? $request->counterparty.(filled($request->counterparty_detail) ? ' ('.$request->counterparty_detail.')' : '')
            : null;

        $pdf = Pdf::loadView('pdf.concept', [
            'request' => $request,
            'title' => __('concept.title', ['service' => $service]),
            'company' => (string) config('branding.name'),
            'evaluated' => mb_strtoupper((string) $request->name_of_the_evaluated),
            'documentType' => CatalogItem::labelFor(Catalog::DocumentTypes, $request->type_document),
            'personType' => CatalogItem::labelFor(Catalog::PersonTypes, $request->person_type),
            'client' => $request->user?->company?->name,
            'counterparty' => $counterparty,
            'service' => $service,
            'requestedAt' => $request->created_at?->timezone($timezone)->format('d/m/Y'),
            'verifiedAt' => ($request->date_end_service ?? now())->timezone($timezone)->format('d/m/Y'),
            'issuedAt' => ($request->conceptIssuedAt() ?? $verification->issued_at)->timezone($timezone)->format('d/m/Y'),
            'expiresAt' => ($request->conceptExpiresAt() ?? $verification->issued_at->copy()->addMonthsNoOverflow((int) config('compliance.requests.validity_months')))->timezone($timezone)->format('d/m/Y'),
            'signedAt' => $verification->issued_at->timezone($timezone)->format('d/m/Y h:i A'),
            'consult' => filled($request->num_consult) ? config('compliance.concept.consult_prefix').trim($request->num_consult) : __('concept.undefined'),
            'resultLabel' => $result->label ?? (string) $request->result,
            'resultText' => (string) ($result?->setting('concept_text') ?? ''),
            'resultColor' => (string) ($result?->setting('concept_color') ?? '#33414f'),
            'resultBackground' => self::BACKGROUNDS[$result->color ?? ''] ?? '#f5f7f9',
            'sources' => (array) __('concept.sources'),
            'notes' => array_values(array_filter([
                trim((string) $request->observacion),
                trim(strip_tags((string) $request->operador_to_customer_comment)),
            ])),
            'signer' => $signer,
            'verification' => $verification,
            'verifyHost' => preg_replace('#^https?://#', '', route('concepts.verify')),
            'qr' => (new QRCode(new QROptions(['outputBase64' => true, 'scale' => 6])))->render($verifyUrl),
            'logo' => is_file($logo = public_path((string) config('mail-branding.header_logo'))) ? $logo : null,
            'colors' => config('branding.colors'),
        ])->setPaper('A4')->setOption(['defaultFont' => 'dejavu sans', 'dpi' => 96, 'isFontSubsettingEnabled' => true]);

        // "Página X de Y" al final, cuando ya se sabe cuántas páginas tiene (como el PDF de actas).
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $text = (string) __('concept.page');
        $width = $dompdf->getFontMetrics()->getTextWidth(str_replace(['{PAGE_NUM}', '{PAGE_COUNT}'], '0', $text), $font, 7);
        $canvas->page_text($canvas->get_width() - $width - 54, $canvas->get_height() - 22, $text, $font, 7, [0.42, 0.46, 0.51]);

        return (string) $dompdf->output();
    }

    public function fileName(ServiceRequest $request): string
    {
        return "Concepto_{$request->code}.pdf";
    }

    /** Quién firma: el oficial firmante de la empresa (activo) o, si no, el operador. */
    private function signer(ServiceRequest $request): ?User
    {
        $officer = $request->user?->company?->conceptSigner;

        return $officer?->is_active ? $officer : $request->operator;
    }
}
