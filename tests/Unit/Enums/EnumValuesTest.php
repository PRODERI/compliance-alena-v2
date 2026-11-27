<?php

use App\Enums\AiResponseStatus;
use App\Enums\Catalog;
use App\Enums\MeetingSignatureStatus;
use App\Enums\Permission;
use App\Enums\ServiceRequestDocumentKind;
use App\Enums\ServiceRequestStatus;

/*
 * Solo quedan como enum los valores que el código necesita conocer (estados del flujo, permisos que se
 * verifican, archivos del sistema). Son los strings guardados en producción: no cambiarlos sin migrar datos.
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
    'estado' => [ServiceRequestStatus::class, ['Pendiente', 'En proceso', 'Realizado', 'Cancelada', 'Intensificada', 'Cancelada por el cliente', 'Rechazada']],
    'respuesta IA' => [AiResponseStatus::class, ['Pendiente', 'Aprobada', 'Rechazada']],
    'firmas de acta' => [MeetingSignatureStatus::class, [1, 2, 3]],
    'archivos del sistema' => [ServiceRequestDocumentKind::class, ['ddi_additional_files', 'result_document', 'concept_document', 'custom_concept_document']],
]);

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
    ServiceRequestStatus::class, AiResponseStatus::class, MeetingSignatureStatus::class,
    ServiceRequestDocumentKind::class, Permission::class, Catalog::class,
]);
