<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\ServiceRequestDocumentKind;
use App\Models\ServiceRequestDocument;
use App\Models\User;
use App\Services\DocumentStorage;
use App\Support\UserAgent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Descarga de un documento de solicitud por enlace firmado y con sesión (corrige §1.3: en v1 bastaba un
 * base64 adivinable). Con ?ver=1 (parte de la firma) se muestra en el navegador en lugar de descargarse.
 * Cuando un cliente abre el informe de resultado, queda registrada la lectura.
 */
class DocumentController
{
    public function __invoke(Request $request, ServiceRequestDocument $document, DocumentStorage $storage): Response
    {
        /** @var User $user */
        $user = $request->user();

        Gate::authorize('view', $document->serviceRequest);

        if ($document->kind === ServiceRequestDocumentKind::ResultReport->value && ! $user->checkPermissionTo(Permission::OperatorService->value)) {
            $document->serviceRequest->reads()->create([
                'ip_address' => (string) $request->ip(),
                'browser' => UserAgent::browser($request->userAgent()),
                'device' => UserAgent::device($request->userAgent()),
            ]);
        }

        return $storage->download($document, inline: $request->boolean('ver'));
    }
}
