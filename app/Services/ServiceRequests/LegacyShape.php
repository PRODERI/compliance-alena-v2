<?php

namespace App\Services\ServiceRequests;

use App\Enums\ServiceRequestDocumentKind;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestDocument;
use App\Models\ServiceRequestMember;

/**
 * Reconstruye los JSON `formats` y `members` con la forma que tenían en v1, para los contratos externos
 * que la esperan (webhook de Alena Diligence; vistas por cliente del P12).
 */
class LegacyShape
{
    /**
     * `formats`: { clave_de_carga: ruta } y `ddi_additional_files`: [rutas], en el orden en que se cargaron.
     *
     * @return array<string, string|list<string>>
     */
    public function formats(ServiceRequest $request): array
    {
        $formats = [];

        $request->documents
            ->sortBy('id')
            ->filter(fn (ServiceRequestDocument $document) => ! in_array($document->systemKind(), [
                ServiceRequestDocumentKind::ResultReport, ServiceRequestDocumentKind::Concept, ServiceRequestDocumentKind::CustomConcept,
            ], true))
            ->each(function (ServiceRequestDocument $document) use (&$formats) {
                if ($document->kind === ServiceRequestDocumentKind::DdiAdditional->value) {
                    $formats[$document->kind][] = $document->path;

                    return;
                }

                $formats[$document->kind] = $document->path;
            });

        return $formats;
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
}
