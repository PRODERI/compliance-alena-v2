<?php

namespace App\Actions\ServiceRequests;

use App\Enums\ServiceRequestDocumentKind;
use App\Enums\ServiceRequestStatus;
use App\Mail\ServiceRequests\DdiDocumentsUploaded;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\DocumentStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * El cliente adjunta, una sola vez, los documentos que el operador pidió al intensificar (v1: acción
 * "Adjuntar documentos adicionales"). Avisa al operador asignado.
 */
class UploadDdiDocuments
{
    public function __construct(private DocumentStorage $storage) {}

    public static function isPending(ServiceRequest $request): bool
    {
        return $request->status === ServiceRequestStatus::Intensified
            && filled($request->ddi_requested_docs)
            && $request->ddi_docs_uploaded_at === null;
    }

    /** @param  list<string>  $paths  rutas ya guardadas en el disco de documentos */
    public function handle(User $actor, ServiceRequest $request, array $paths): ServiceRequest
    {
        $request->refresh();

        if (! self::isPending($request)) {
            throw ValidationException::withMessages(['files' => 'Esta solicitud no espera documentos adicionales.']);
        }

        if ($paths === []) {
            throw ValidationException::withMessages(['files' => 'Adjunte al menos un documento.']);
        }

        DB::transaction(function () use ($actor, $request, $paths) {
            foreach ($paths as $position => $path) {
                $request->documents()->create([
                    'kind' => ServiceRequestDocumentKind::DdiAdditional->value,
                    'position' => $position,
                    'source_shape' => 'list',
                    'disk' => $this->storage->disk(),
                    'path' => $path,
                    'original_name' => basename($path),
                    'uploaded_by' => $actor->id,
                ]);
            }

            $request->update(['ddi_docs_uploaded_at' => now()]);
        });

        if ($request->operator?->email) {
            Mail::to($request->operator)->queue(new DdiDocumentsUploaded($request));
        }

        return $request;
    }
}
