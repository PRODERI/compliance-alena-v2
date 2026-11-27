<?php

use App\Enums\AiResponseStatus;
use App\Enums\CompanyIdentificationType;
use App\Enums\DocumentType;
use App\Enums\MeetingAssistantType;
use App\Enums\MeetingModality;
use App\Enums\MeetingSignatureStatus;
use App\Enums\Permission;
use App\Enums\PersonType;
use App\Enums\RoleName;
use App\Enums\ServiceRequestDocumentKind;
use App\Enums\ServiceRequestResult;
use App\Enums\ServiceRequestStatus;
use App\Enums\ServiceType;

/*
 * Estos valores son los que hay guardados en la base de producción de v1 (inventario P1).
 * Si una prueba falla, el ETL dejaría de leer datos reales: no cambiar el valor, sino migrar los datos.
 */

/**
 * @param  class-string<BackedEnum>  $enum
 * @return list<int|string>
 */
function enumValues(string $enum): array
{
    return array_map(fn (BackedEnum $case) => $case->value, $enum::cases());
}

it('fija los strings de v1', function (string $enum, array $values) {
    expect(enumValues($enum))->toBe($values);
})->with([
    'tipo de servicio' => [ServiceType::class, ['Debida Diligencia', 'Debida Diligencia Intensificada']],
    'estado' => [ServiceRequestStatus::class, ['Pendiente', 'En proceso', 'Realizado', 'Cancelada', 'Intensificada', 'Cancelada por el cliente', 'Rechazada']],
    'resultado' => [ServiceRequestResult::class, ['Favorable', 'Desfavorable', 'Sin Definir', 'Favorable con observación', 'Para revisión']],
    'tipo de persona' => [PersonType::class, ['Natural', 'Juridica']],
    'tipo de documento' => [DocumentType::class, ['Cedula de Ciudadania', 'NIT', 'NIT Extranjero', 'Permiso de Permanencia', 'Personas expuestas políticamente']],
    'identificación de empresa' => [CompanyIdentificationType::class, ['cc', 'ce', 'nit', 'pp', 'ppt', 'pep']],
    'respuesta IA' => [AiResponseStatus::class, ['Pendiente', 'Aprobada', 'Rechazada']],
    'firmas de acta' => [MeetingSignatureStatus::class, [1, 2, 3]],
    'modalidad de acta' => [MeetingModality::class, ['virtual', 'presencial']],
    'tipo de asistente' => [MeetingAssistantType::class, ['Organizador', 'Participante']],
    'roles' => [RoleName::class, ['Root', 'Admin', 'Standard', 'Oficial de Cumplimiento', 'Operador', 'Empleados', 'acoficum', 'soporte_administrativo']],
]);

it('reconoce todas las claves del JSON formats de producción', function () {
    $productionKeys = [
        'identification_document_file', 'knowledge_format_file', 'other_file', 'rut_file', 'payment_slip_file',
        'credit_application_file', 'vixor_file', 'chamber_commerce_file', 'shareholding_composition_file',
        'statement_income_file', 'bank_certification_file', 'financial_state_file', 'commercial_references_file',
        'ddi_additional_files',
    ];

    foreach ($productionKeys as $key) {
        expect(ServiceRequestDocumentKind::from($key)->isClientUpload())->toBeTrue();
    }

    expect(ServiceRequestDocumentKind::Concept->isClientUpload())->toBeFalse();
});

it('conserva los permisos de producción que siguen vigentes', function () {
    $values = enumValues(Permission::class);

    expect($values)->toContain('root', 'admin', 'Oficial de Cumplimiento', 'operador.service', 'service.requests', 'service.history', 'support.agent');
    expect($values)->not->toContain('contador', 'administrativo', 'management', 'operador.provider.index');
});

it('todos los casos tienen etiqueta', function (string $enum) {
    foreach ($enum::cases() as $case) {
        expect($case->getLabel())->not->toBe('');
    }
})->with([
    ServiceType::class, ServiceRequestStatus::class, ServiceRequestResult::class, PersonType::class,
    DocumentType::class, CompanyIdentificationType::class, AiResponseStatus::class, MeetingSignatureStatus::class,
    MeetingModality::class, MeetingAssistantType::class, RoleName::class, Permission::class, ServiceRequestDocumentKind::class,
]);
