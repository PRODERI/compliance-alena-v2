<?php

namespace App\Http\Controllers;

use App\Enums\ServiceRequestDocumentKind;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestDocument;
use App\Services\DocumentStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enlaces de v1 que ya salieron en correos (§5.4). v1 los servía sin sesión con un base64 adivinable
 * ("code=…&informe=N" o la ruta del archivo). Aquí exigen sesión y permiso sobre la solicitud, y redirigen al
 * enlace firmado nuevo; la lectura queda registrada al abrir el documento.
 */
class LegacyLinkController
{
    public function __construct(private readonly DocumentStorage $storage) {}

    /** /operaciones/service-request/documents/{base64}: informe de resultado. */
    public function result(string $base64): RedirectResponse
    {
        return $this->document($base64, ServiceRequestDocumentKind::ResultReport);
    }

    /** /operaciones/service-request/documents/concepts/{base64}: concepto cargado. */
    public function concept(string $base64): RedirectResponse
    {
        return $this->document($base64, ServiceRequestDocumentKind::Concept);
    }

    /** /operaciones/service-request/download-concept/{base64}: concepto en PDF. */
    public function conceptPdf(string $base64): RedirectResponse
    {
        $this->guardExpiry();

        return redirect(ConceptController::signedUrl($this->request($base64)));
    }

    /** /documents/formats/{base64} y /documents/supplers/{base64}: con sesión y permiso sobre la solicitud. */
    public function file(string $base64): Response
    {
        $this->guardExpiry();
        $path = base64_decode($base64, true);
        abort_unless(is_string($path) && trim($path) !== '', 404);

        $document = ServiceRequestDocument::query()->with('serviceRequest')->where('path', $path)->first();
        abort_unless($document instanceof ServiceRequestDocument && Gate::allows('view', $document->serviceRequest), 404);

        return $this->storage->download($document);
    }

    /** /operations/service-request/send-comments/{base64}: respuesta de proveedores de servicios que ya no existen. */
    public function gone(): Response
    {
        abort(410, 'Este enlace era de un servicio que ya no se presta.');
    }

    private function document(string $base64, ServiceRequestDocumentKind $kind): RedirectResponse
    {
        $this->guardExpiry();
        $request = $this->request($base64);
        $index = (int) ($this->params($base64)['informe'] ?? 0);

        $document = $request->documents()->where('kind', $kind->value)->orderBy('position')->orderBy('id')->skip(max(0, $index))->first();
        abort_unless($document instanceof ServiceRequestDocument, 404, 'No se encontró el documento.');

        return redirect($this->storage->signedUrl($document));
    }

    private function request(string $base64): ServiceRequest
    {
        $code = (string) ($this->params($base64)['code'] ?? '');
        $request = ServiceRequest::query()->where('code', $code)->first();

        // Quien no puede ver la solicitud recibe el mismo 404 que si no existiera.
        abort_unless($request instanceof ServiceRequest && Gate::allows('view', $request), 404, 'No se encontró la solicitud.');

        return $request;
    }

    /** @return array<string, string> */
    private function params(string $base64): array
    {
        $decoded = base64_decode($base64, true);
        abort_unless(is_string($decoded) && $decoded !== '', 404);
        parse_str($decoded, $params);

        return array_map(fn ($value) => is_string($value) ? $value : '', $params);
    }

    private function guardExpiry(): void
    {
        $until = config('compliance.legacy_links_until');
        abort_if(filled($until) && now()->greaterThan(Carbon::parse((string) $until)->endOfDay()), 410, 'Este enlace venció. Ingrese a la plataforma para ver el documento.');
    }
}
