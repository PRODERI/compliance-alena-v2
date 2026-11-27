<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Catálogos de negocio que existen. Los ítems de cada uno (valores, etiquetas, colores, reglas)
 * viven en la tabla catalog_items y se editan desde la aplicación.
 */
enum Catalog: string implements HasLabel
{
    case ServiceTypes = 'service_types';
    case Results = 'results';
    case PersonTypes = 'person_types';
    case DocumentTypes = 'document_types';
    case CompanyIdentificationTypes = 'company_identification_types';
    case DocumentKinds = 'document_kinds';
    case MemberRoles = 'member_roles';
    case MeetingModalities = 'meeting_modalities';
    case MeetingAssistantTypes = 'meeting_assistant_types';

    public function getLabel(): string
    {
        return match ($this) {
            self::ServiceTypes => 'Tipos de servicio',
            self::Results => 'Resultados de la solicitud',
            self::PersonTypes => 'Tipos de persona',
            self::DocumentTypes => 'Tipos de documento del evaluado',
            self::CompanyIdentificationTypes => 'Tipos de identificación de empresas',
            self::DocumentKinds => 'Documentos que carga el cliente',
            self::MemberRoles => 'Roles de miembros adicionales',
            self::MeetingModalities => 'Modalidades de acta',
            self::MeetingAssistantTypes => 'Tipos de asistente a actas',
        };
    }
}
