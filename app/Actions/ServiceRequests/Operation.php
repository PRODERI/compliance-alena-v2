<?php

namespace App\Actions\ServiceRequests;

use App\Enums\ServiceRequestDocumentKind;
use App\Enums\ServiceRequestStatus;
use App\Mail\ServiceRequests\StatusChanged;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\DocumentStorage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** Piezas comunes de las acciones del operador: validar la transición, guardar archivos y avisar. */
abstract class Operation
{
    public function __construct(protected DocumentStorage $storage) {}

    protected function ensureTransition(ServiceRequest $request, ServiceRequestStatus $to): void
    {
        if (! $request->status->canTransitionTo($to)) {
            throw ValidationException::withMessages([
                'status' => "Una solicitud {$request->status->getLabel()} no puede pasar a {$to->getLabel()}.",
            ]);
        }
    }

    protected function notifyClient(ServiceRequest $request): void
    {
        Mail::to($request->user)->queue(new StatusChanged($request));
    }

    /**
     * Guarda archivos ya subidos al disco de documentos (o enlaces) y deja el evento en el historial.
     *
     * @param  list<string>  $paths
     */
    protected function storeDocuments(User $actor, ServiceRequest $request, ServiceRequestDocumentKind $kind, array $paths, bool $asUrl = false): void
    {
        if ($paths === []) {
            return;
        }

        $request->documents()->where('kind', $kind->value)->delete();

        foreach ($paths as $position => $path) {
            $request->documents()->create([
                'kind' => $kind->value,
                'position' => $position,
                'source_shape' => count($paths) > 1 ? 'list' : 'string',
                'disk' => $asUrl ? DocumentStorage::URL_DISK : $this->storage->disk(),
                'path' => $path,
                'original_name' => $asUrl ? null : basename($path),
                'uploaded_by' => $actor->id,
            ]);
        }

        activity(ServiceRequest::ACTIVITY_LOG)
            ->performedOn($request)
            ->causedBy($actor)
            ->event('documents')
            ->withProperties(['kind' => $kind->value, 'count' => count($paths)])
            ->log($kind->getLabel());
    }
}
