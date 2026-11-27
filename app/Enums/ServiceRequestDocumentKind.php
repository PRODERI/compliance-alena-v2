<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Archivos que produce el propio flujo (no los elige el negocio). Los documentos que carga el cliente
 * son configurables: catálogo document_kinds, con la misma clave que el JSON formats de v1.
 */
enum ServiceRequestDocumentKind: string implements HasLabel
{
    case DdiAdditional = 'ddi_additional_files';
    case ResultReport = 'result_document';
    case Concept = 'concept_document';
    case CustomConcept = 'custom_concept_document';

    public function getLabel(): string
    {
        return match ($this) {
            self::DdiAdditional => 'Documentos adicionales DDI',
            self::ResultReport => 'Informe de resultado',
            self::Concept => 'Concepto',
            self::CustomConcept => 'Concepto del oficial de cumplimiento',
        };
    }
}
