<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\ServiceRequestDocumentKind;
use App\Enums\ServiceRequestStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\ConceptPdf;
use App\Services\DocumentStorage;
use App\Support\UserAgent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/** Concepto de una solicitud realizada: el cargado por el Oficial o el generado (v1: downloadConceptPdf). */
class ConceptController
{
    public static function signedUrl(ServiceRequest $request): string
    {
        return URL::temporarySignedRoute('concepts.show', now()->addMinutes((int) config('compliance.documents.link_minutes')), ['serviceRequest' => $request]);
    }

    public function __invoke(Request $http, ServiceRequest $serviceRequest, ConceptPdf $pdf, DocumentStorage $storage): Response
    {
        Gate::authorize('view', $serviceRequest);

        abort_unless($serviceRequest->status === ServiceRequestStatus::Done && filled($serviceRequest->result), 404, 'La solicitud no tiene un concepto emitido.');

        /** @var User $user */
        $user = $http->user();

        if (! $user->checkPermissionTo(Permission::OperatorService->value)) {
            $serviceRequest->reads()->create([
                'ip_address' => (string) $http->ip(),
                'browser' => UserAgent::browser($http->userAgent()),
                'device' => UserAgent::device($http->userAgent()),
            ]);
        }

        $custom = $serviceRequest->documents()->where('kind', ServiceRequestDocumentKind::CustomConcept->value)->latest('id')->first();

        if ($custom) {
            return $storage->download($custom);
        }

        return response($pdf->render($serviceRequest), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf->fileName($serviceRequest).'"',
        ]);
    }
}
