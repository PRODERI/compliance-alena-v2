<?php

namespace App\Services\ClientViews;

use App\Enums\ServiceRequestDocumentKind;
use Illuminate\Database\Connection;
use InvalidArgumentException;

/**
 * SELECT de una vista por cliente con el contrato de v1 (D10): las 45 columnas de `service_requests` de v1,
 * en el mismo orden y con tipos compatibles, calculadas sobre el esquema de v2. Solo MySQL 8.0.14+ (usa
 * JSON_ARRAYAGG como función de ventana para conservar el orden de los arreglos).
 *
 * - Columnas que v2 no tiene (proveedor, poligrafía, visita, facturación): el valor que v1 les daba
 *   (ver config/client_views.php).
 * - `formats`, `members`, `result_document` y `concept_document`: reconstruidos desde las tablas
 *   normalizadas con la forma de v1 (source_shape / source_key), como App\Services\ServiceRequests\LegacyShape.
 */
final class ClientViewQuery
{
    /** Las 45 columnas del contrato, en el orden de v1. */
    public const COLUMNS = [
        'id', 'user_operador_id', 'user_id', 'provider_visit_id', 'provider_polygraphy_id', 'code', 'type_service',
        'name_of_the_evaluated', 'identification_number', 'type_document', 'person_type', 'counterparty', 'workstation',
        'phone_1', 'phone_2', 'address', 'city', 'customer_comment', 'operador_comment', 'supplier_comment',
        'operador_to_supplier_comment', 'operador_to_customer_comment', 'formats', 'members', 'result', 'is_pep',
        'result_document', 'supplier_result_document', 'supplier_status', 'date_of_polygraphy',
        'date_of_polygraphy_finalized', 'date_of_visit', 'date_of_visit_finalized', 'num_fact_supplier', 'num_fact',
        'date_modify_num_fact', 'num_siigo', 'date_modify_num_siigo', 'status_accounting', 'status_payment_supplier',
        'status', 'date_end_service', 'created_at', 'updated_at', 'concept_document',
    ];

    public function __construct(private readonly Connection $db) {}

    public function select(string $companyId): string
    {
        if (preg_match('/^[0-9a-fA-F-]{36}$/', $companyId) !== 1) {
            throw new InvalidArgumentException('El ID de la empresa no es un UUID válido.');
        }

        $expressions = $this->expressions();
        $select = implode(",\n    ", array_map(fn (string $column) => "{$expressions[$column]} AS `{$column}`", self::COLUMNS));

        return <<<SQL
            SELECT
                {$select}
            FROM service_requests sr
            JOIN users u ON u.id = sr.user_id
            WHERE u.company_id = {$this->db->getPdo()->quote($companyId)} AND sr.deleted_at IS NULL
            SQL;
    }

    /** @return array<string, string> */
    private function expressions(): array
    {
        $old = "sr.created_at < {$this->date('legacy_blank_until')}";
        $legacyBlank = "CAST(CASE WHEN {$old} THEN '' END AS CHAR(255))";
        $legacyBlankText = "CAST(CASE WHEN {$old} THEN '' END AS CHAR(16777216))";
        $nullId = 'CAST(NULL AS CHAR(36))';
        $nullDate = 'CAST(NULL AS DATETIME)';
        $emptyJson = "CASE WHEN {$old} THEN JSON_OBJECT() ELSE JSON_ARRAY() END";

        $columns = array_fill_keys(self::COLUMNS, null);
        foreach (['id', 'user_operador_id', 'user_id', 'code', 'type_service', 'name_of_the_evaluated', 'identification_number',
            'type_document', 'person_type', 'counterparty', 'workstation', 'phone_1', 'phone_2', 'address', 'city',
            'customer_comment', 'operador_comment', 'operador_to_customer_comment', 'result', 'status',
            'date_end_service', 'created_at', 'updated_at'] as $column) {
            $columns[$column] = "sr.{$column}";
        }

        return [
            ...$columns,
            'provider_visit_id' => $nullId,
            'provider_polygraphy_id' => $nullId,
            'supplier_comment' => $legacyBlankText,
            'operador_to_supplier_comment' => $legacyBlankText,
            'formats' => "COALESCE({$this->formatsQuery()}, {$emptyJson})",
            'members' => "COALESCE({$this->membersQuery()}, {$emptyJson})",
            'is_pep' => "CAST(CASE sr.is_pep WHEN 1 THEN 'Sí' WHEN 0 THEN 'No' END AS CHAR(2))",
            'result_document' => $this->resultDocumentQuery(),
            'supplier_result_document' => $legacyBlank,
            'supplier_status' => $legacyBlank,
            'date_of_polygraphy' => $nullDate,
            'date_of_polygraphy_finalized' => $nullDate,
            'date_of_visit' => $nullDate,
            'date_of_visit_finalized' => $nullDate,
            'num_fact_supplier' => $legacyBlank,
            'num_fact' => $legacyBlank,
            'date_modify_num_fact' => $nullDate,
            'num_siigo' => $legacyBlank,
            'date_modify_num_siigo' => $nullDate,
            'status_accounting' => "CAST(CASE WHEN sr.date_end_service >= {$this->date('billing_status_since')} THEN 'Por facturar' ELSE '' END AS CHAR(12))",
            'status_payment_supplier' => "CAST('' AS CHAR(19))",
            'concept_document' => "COALESCE({$this->firstPathQuery(ServiceRequestDocumentKind::Concept)}, {$legacyBlankText})",
        ];
    }

    /**
     * Valor de cada tipo de documento de la solicitud `sr`, con la forma de v1:
     * 'string' → la ruta; 'list' → arreglo en orden; 'object' → {clave_de_carga: ruta}.
     * Es una subconsulta correlacionada: usa el índice (service_request_id, kind) y solo lee esa solicitud.
     */
    private function kindValuesQuery(string $kindCondition): string
    {
        $window = 'PARTITION BY d.kind ORDER BY d.position, d.id';

        return <<<SQL
            SELECT x.kind, x.shape, x.list_value,
                CASE x.shape
                    WHEN 'string' THEN JSON_EXTRACT(JSON_ARRAY(x.first_path), '$[0]')
                    WHEN 'list' THEN x.list_value
                    ELSE x.object_value
                END AS value
            FROM (
                SELECT d.kind,
                    FIRST_VALUE(d.source_shape) OVER ({$window}) AS shape,
                    FIRST_VALUE(d.path) OVER ({$window}) AS first_path,
                    JSON_ARRAYAGG(d.path) OVER ({$window} ROWS BETWEEN UNBOUNDED PRECEDING AND UNBOUNDED FOLLOWING) AS list_value,
                    JSON_OBJECTAGG(COALESCE(NULLIF(d.source_key, ''), CAST(d.position AS CHAR)), d.path) OVER (PARTITION BY d.kind) AS object_value,
                    ROW_NUMBER() OVER ({$window}) AS rn
                FROM service_request_documents d
                WHERE d.service_request_id = sr.id AND {$kindCondition}
            ) x
            WHERE x.rn = 1
            SQL;
    }

    private function formatsQuery(): string
    {
        $excluded = implode(', ', array_map(fn (ServiceRequestDocumentKind $kind) => "'{$this->kind($kind)}'", [
            ServiceRequestDocumentKind::ResultReport, ServiceRequestDocumentKind::Concept, ServiceRequestDocumentKind::CustomConcept,
        ]));

        return "(SELECT JSON_OBJECTAGG(k.kind, k.value) FROM ({$this->kindValuesQuery("d.kind NOT IN ({$excluded})")}) k)";
    }

    /** `result_document`: ruta suelta o arreglo JSON en texto, como en v1. */
    private function resultDocumentQuery(): string
    {
        $kind = $this->kind(ServiceRequestDocumentKind::ResultReport);

        return "(SELECT CASE k.shape WHEN 'string' THEN JSON_UNQUOTE(k.value) ELSE {$this->phpJson('k.list_value')} END "
            ."FROM ({$this->kindValuesQuery("d.kind = '{$kind}'")}) k)";
    }

    private function firstPathQuery(ServiceRequestDocumentKind $kind): string
    {
        return "(SELECT d.path FROM service_request_documents d WHERE d.service_request_id = sr.id AND d.kind = '{$this->kind($kind)}' "
            .'ORDER BY d.position, d.id LIMIT 1)';
    }

    private function membersQuery(): string
    {
        return '(SELECT JSON_OBJECTAGG(COALESCE(NULLIF(mm.repeater_key, \'\'), CAST(mm.position AS CHAR)), '
            ."JSON_OBJECT('type_document', mm.type_document, 'identification_number', mm.identification_number, 'name', mm.name, 'role', mm.role)) "
            .'FROM service_request_members mm WHERE mm.service_request_id = sr.id)';
    }

    /** Texto JSON como lo guardaba v1: sin espacio entre elementos (MySQL pone ", "). */
    private function phpJson(string $json): string
    {
        return "REPLACE(CAST({$json} AS CHAR), '\", \"', '\",\"')";
    }

    private function date(string $key): string
    {
        return $this->db->getPdo()->quote((string) config("client_views.{$key}"));
    }

    private function kind(ServiceRequestDocumentKind $kind): string
    {
        return $kind->value;
    }
}
