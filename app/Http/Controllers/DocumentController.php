<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\ServiceRequestDocumentKind;
use App\Models\ServiceRequestDocument;
use App\Models\User;
use App\Services\DocumentStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Descarga de un documento de solicitud por enlace firmado y con sesión (corrige §1.3: en v1 bastaba un
 * base64 adivinable). Cuando un cliente abre el informe de resultado, queda registrada la lectura.
 */
class DocumentController
{
    public function __invoke(Request $request, ServiceRequestDocument $document, DocumentStorage $storage): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        Gate::authorize('view', $document->serviceRequest);

        if ($document->kind === ServiceRequestDocumentKind::ResultReport->value && ! $user->checkPermissionTo(Permission::OperatorService->value)) {
            $document->serviceRequest->reads()->create([
                'ip_address' => (string) $request->ip(),
                'browser' => substr((string) $request->userAgent(), 0, 255),
                'device' => $this->device((string) $request->userAgent()),
            ]);
        }

        return $storage->download($document);
    }

    private function device(string $userAgent): string
    {
        return match (true) {
            (bool) preg_match('/tablet|ipad/i', $userAgent) => 'Tableta',
            (bool) preg_match('/mobile|android|iphone/i', $userAgent) => 'Celular',
            default => 'Computador',
        };
    }
}
