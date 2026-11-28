<?php

namespace App\Http\Controllers;

use App\Enums\Catalog;
use App\Models\CatalogItem;
use App\Services\Concepts\ConceptVerifications;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Página pública para comprobar un concepto con su código de verificación (el QR del PDF lleva a /verificar/{código}).
 * Muestra solo lo necesario para confirmar que es auténtico y vigente: el nombre y el documento del evaluado van
 * parcialmente ocultos (Ley 1581 de 2012).
 */
class ConceptVerificationController
{
    public function form(Request $request): View|RedirectResponse
    {
        if (filled($code = $request->query('codigo'))) {
            return redirect()->route('concepts.verify.show', ['code' => strtoupper(trim((string) $code))]);
        }

        return $this->page(['state' => null, 'code' => null]);
    }

    public function show(string $code, ConceptVerifications $verifications): View
    {
        $verification = $verifications->find($code);

        if ($verification === null) {
            return $this->page(['state' => 'missing', 'code' => $code]);
        }

        $request = $verification->serviceRequest;
        $result = CatalogItem::item(Catalog::Results, $verification->result);

        return $this->page([
            'state' => $verification->replaced_at ? 'replaced' : 'valid',
            'code' => $verification->code,
            'resultLabel' => $result->label ?? $verification->result,
            'resultColor' => (string) ($result?->setting('concept_color') ?? '#33414f'),
            'requestCode' => $request->code,
            'evaluated' => ConceptVerifications::maskName((string) $request->name_of_the_evaluated),
            'document' => trim((CatalogItem::labelFor(Catalog::DocumentTypes, $request->type_document) ?? '').' '.ConceptVerifications::maskIdentification((string) $request->identification_number)),
            'issuedAt' => $verification->issued_at->timezone(config('compliance.display_timezone'))->format('d/m/Y h:i A'),
        ]);
    }

    /** @param array<string, mixed> $data */
    private function page(array $data): View
    {
        return view('concepts.verify', [
            ...$data,
            'company' => (string) config('branding.name'),
            'logo' => (string) config('branding.logo'),
            'colors' => config('branding.colors'),
        ]);
    }
}
