<?php

namespace App\Services\ServiceRequests;

use App\Enums\ServiceRequestDocumentKind;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestDocument;
use App\Models\ServiceRequestMember;
use Illuminate\Support\Collection;

/**
 * Reconstruye los JSON de v1 (`formats`, `members`, `result_document`) con la misma forma y orden que se
 * guardaban, para los contratos externos que los esperan (webhook de Alena Diligence; vistas por cliente
 * del P12). La forma de cada archivo está en source_shape / source_key (ver la migración).
 */
class LegacyShape
{
    /** @return array<string, mixed> */
    public function formats(ServiceRequest $request): array
    {
        return $request->documents
            ->sortBy('id')
            ->reject(fn (ServiceRequestDocument $document) => in_array($document->systemKind(), [
                ServiceRequestDocumentKind::ResultReport, ServiceRequestDocumentKind::Concept, ServiceRequestDocumentKind::CustomConcept,
            ], true))
            ->groupBy('kind')
            ->map(fn (Collection $documents) => $this->value($documents))
            ->all();
    }

    /**
     * `result_document`: una ruta suelta o un arreglo JSON de rutas, como en v1.
     */
    public function resultDocument(ServiceRequest $request): ?string
    {
        $reports = $request->documents
            ->where('kind', ServiceRequestDocumentKind::ResultReport->value)
            ->sortBy('position');

        if ($reports->isEmpty()) {
            return null;
        }

        $value = $this->value($reports->values());

        if (is_string($value)) {
            return $value;
        }

        return json_encode(array_values((array) $value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: null;
    }

    /**
     * `members`: { clave_del_repetidor: {type_document, identification_number, name, role} }.
     *
     * @return array<string, array<string, string|null>>
     */
    public function members(ServiceRequest $request): array
    {
        return $request->members
            ->mapWithKeys(fn (ServiceRequestMember $member) => [
                ($member->repeater_key ?: (string) $member->position) => [
                    'type_document' => $member->type_document,
                    'identification_number' => $member->identification_number,
                    'name' => $member->name,
                    'role' => $member->role,
                ],
            ])
            ->all();
    }

    /** @param  Collection<int, ServiceRequestDocument>  $documents */
    private function value(Collection $documents): mixed
    {
        $documents = $documents->sortBy('position')->values();
        $first = $documents->first();

        if ($first === null) {
            return null;
        }

        return match ($first->source_shape) {
            'string' => $first->path,
            'list' => $documents->pluck('path')->all(),
            default => $documents->mapWithKeys(fn (ServiceRequestDocument $d) => [($d->source_key ?: (string) $d->position) => $d->path])->all(),
        };
    }
}
