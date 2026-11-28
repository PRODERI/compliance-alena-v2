<?php

namespace App\Legacy;

use App\Enums\ServiceRequestDocumentKind;
use Illuminate\Support\Carbon;

/**
 * Interpreta los JSON de v1 con todas las formas que hay en producción (inventario P1):
 * - formats: objeto {clave_de_carga: valor} donde valor es {uuid: ruta} (1 a 3 archivos), [rutas], "ruta"
 *   o null; 11 filas traen formats como arreglo vacío.
 * - result_document: arreglo JSON de rutas o ruta suelta.
 * - members: objeto {uuid: {type_document, identification_number, name, role}}, objeto o arreglo vacío, o null.
 */
class LegacyJson
{
    /**
     * Una fecha de una columna DATETIME de v1 (hora local de su servidor) pasada a UTC, como guarda v2. Las
     * columnas TIMESTAMP no pasan por aquí: ya vienen en UTC.
     */
    public function localToUtc(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        return Carbon::parse($value, (string) config('legacy.local_timezone'))->utc()->format('Y-m-d H:i:s');
    }

    /**
     * Archivos de una solicitud de v1, en el orden en que estaban guardados.
     *
     * @return list<array{kind: string, position: int, source_key: string|null, source_shape: string, path: string}>
     */
    public function documents(?string $formats, ?string $resultDocument, ?string $concept, ?string $customConcept): array
    {
        $files = [];

        foreach ($this->decodeObject($formats) as $kind => $value) {
            array_push($files, ...$this->files((string) $kind, $value));
        }

        array_push($files, ...$this->files(ServiceRequestDocumentKind::ResultReport->value, $this->decodeLoose($resultDocument)));
        array_push($files, ...$this->files(ServiceRequestDocumentKind::Concept->value, $this->decodeLoose($concept)));
        array_push($files, ...$this->files(ServiceRequestDocumentKind::CustomConcept->value, $this->decodeLoose($customConcept)));

        return $files;
    }

    /**
     * @return list<array{repeater_key: string, position: int, type_document: ?string, identification_number: ?string, name: ?string, role: ?string}>
     */
    public function members(?string $members): array
    {
        $out = [];
        $position = 0;

        foreach ($this->decodeObject($members) as $key => $member) {
            if (! is_array($member)) {
                continue;
            }

            $out[] = [
                'repeater_key' => (string) $key,
                'position' => $position++,
                'type_document' => $this->string($member['type_document'] ?? null),
                'identification_number' => $this->string($member['identification_number'] ?? null),
                'name' => $this->string($member['name'] ?? null),
                'role' => $this->string($member['role'] ?? null),
            ];
        }

        return $out;
    }

    /**
     * @return list<array{kind: string, position: int, source_key: string|null, source_shape: string, path: string}>
     */
    private function files(string $kind, mixed $value): array
    {
        if (is_string($value)) {
            return trim($value) === '' ? [] : [['kind' => $kind, 'position' => 0, 'source_key' => null, 'source_shape' => 'string', 'path' => trim($value)]];
        }

        if (! is_array($value) || $value === []) {
            return [];
        }

        $shape = array_is_list($value) ? 'list' : 'object';
        $files = [];
        $position = 0;

        foreach ($value as $key => $path) {
            if (! is_string($path) || trim($path) === '') {
                continue;
            }

            $files[] = [
                'kind' => $kind,
                'position' => $position++,
                'source_key' => $shape === 'object' ? (string) $key : null,
                'source_shape' => $shape,
                'path' => trim($path),
            ];
        }

        return $files;
    }

    /** @return array<int|string, mixed> */
    private function decodeObject(?string $json): array
    {
        $decoded = $json === null ? null : json_decode($json, true);

        return is_array($decoded) && ! array_is_list($decoded) ? $decoded : [];
    }

    /** Arreglo JSON, texto JSON o ruta suelta sin comillas. */
    private function decodeLoose(?string $value): mixed
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $decoded = json_decode($value, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
    }

    private function string(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}
