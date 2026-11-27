<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Base de v1 de prueba (SQLite en memoria) con las tablas y columnas que lee el ETL y las formas de datos
 * raras que tiene producción (inventario P1). Datos inventados.
 */
class LegacyFixture
{
    public static function create(): void
    {
        config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
        DB::purge('legacy');

        $schema = Schema::connection('legacy');

        $schema->create('companies', function (Blueprint $t) {
            $t->uuid('id');
            foreach (['type', 'nit', 'name', 'email', 'phone', 'address', 'country', 'city', 'billing_time', 'payment_days', 'contract', 'services'] as $c) {
                $t->text($c)->nullable();
            }
            $t->integer('status')->default(1);
            $t->timestamps();
        });
        $schema->create('users', function (Blueprint $t) {
            $t->uuid('id');
            foreach (['company_id', 'name', 'lastname', 'email', 'email_verified_at', 'password', 'remember_token', 'profile_photo_path'] as $c) {
                $t->text($c)->nullable();
            }
            $t->integer('status')->default(1);
            $t->integer('can_view_all_actas')->default(0);
            $t->timestamps();
        });
        $schema->create('profiles', function (Blueprint $t) {
            $t->uuid('id');
            foreach (['user_id', 'workstation', 'department', 'mobile', 'signature_path'] as $c) {
                $t->text($c)->nullable();
            }
            $t->timestamps();
        });
        $schema->create('roles', fn (Blueprint $t) => [$t->uuid('uuid'), $t->string('name'), $t->string('guard_name')]);
        $schema->create('model_has_roles', fn (Blueprint $t) => [$t->uuid('role_uuid'), $t->string('model_type'), $t->uuid('model_uuid')]);
        $schema->create('companies_model_user', fn (Blueprint $t) => [$t->id(), $t->uuid('user_id'), $t->uuid('company_id')]);
        $schema->create('counterparty_types', function (Blueprint $t) {
            $t->uuid('id');
            $t->string('name');
            $t->string('label');
            $t->integer('active')->default(1);
            $t->integer('sort_order')->default(0);
            $t->text('document_config');
            $t->timestamps();
        });
        $schema->create('user_counterparties', function (Blueprint $t) {
            $t->uuid('id');
            $t->uuid('user_id');
            $t->string('counterparty');
            $t->timestamps();
        });
        $schema->create('service_requests', function (Blueprint $t) {
            $t->uuid('id');
            foreach ([
                'user_operador_id', 'user_id', 'code', 'type_service', 'name_of_the_evaluated', 'identification_number', 'type_document',
                'person_type', 'counterparty', 'workstation', 'phone_1', 'phone_2', 'address', 'city', 'customer_comment',
                'operador_comment', 'operador_to_customer_comment', 'observacion', 'ai_response', 'ai_response_status', 'formats',
                'members', 'result', 'is_pep', 'concept_document', 'custom_concept_document', 'result_document', 'status',
                'intensified_at', 'intensified_reason', 'ddi_requested_docs', 'ddi_docs_uploaded_at', 'date_end_service',
                'contact_person_name', 'contact_person_position', 'contact_person_email', 'num_consult',
            ] as $c) {
                $t->text($c)->nullable();
            }
            $t->timestamps();
        });
        $schema->create('service_read_documents', function (Blueprint $t) {
            $t->uuid('id');
            foreach (['service_request_id', 'ip_address', 'browser', 'device'] as $c) {
                $t->text($c)->nullable();
            }
            $t->timestamps();
        });
        $schema->create('metting_documents', function (Blueprint $t) {
            $t->id();
            foreach (['code', 'name', 'date', 'date_start', 'date_end', 'modality', 'objective', 'work_schedule', 'performed_activities', 'conclusions_and_commitments', 'company_id', 'user_id'] as $c) {
                $t->text($c)->nullable();
            }
            $t->integer('status_id');
            $t->timestamps();
        });
        $schema->create('assistants', function (Blueprint $t) {
            $t->id();
            $t->string('fullname');
            $t->string('position');
            $t->string('email');
            $t->timestamps();
        });
        $schema->create('assistant_metting_document', function (Blueprint $t) {
            $t->id();
            $t->integer('assistant_id');
            $t->integer('metting_document_id');
            $t->string('type');
            $t->integer('approved')->nullable();
            foreach (['ip_address', 'browser', 'device', 'comment', 'approval_date'] as $c) {
                $t->text($c)->nullable();
            }
            $t->timestamps();
        });
        $schema->create('metting_document_evidences', function (Blueprint $t) {
            $t->id();
            $t->integer('metting_document_id');
            $t->string('disk');
            $t->string('path');
            $t->string('original_name')->nullable();
            $t->uuid('uploaded_by')->nullable();
            $t->timestamps();
        });
        $schema->create('activity_log', function (Blueprint $t) {
            $t->id();
            foreach (['log_name', 'description', 'subject_type', 'event', 'subject_id', 'causer_type', 'causer_id', 'properties', 'batch_uuid'] as $c) {
                $t->text($c)->nullable();
            }
            $t->timestamps();
        });

        // Soporte: v2 usa el mismo esquema que v1, así que se crean con la migración de v2.
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection('legacy');
        (require database_path('migrations/2026_11_28_200000_create_support_tables.php'))->up();
        DB::setDefaultConnection($default);

        self::seed();
    }

    private static function seed(): void
    {
        $db = DB::connection('legacy');
        $at = '2026-05-01 14:00:00';

        $db->table('companies')->insert([
            ['id' => 'c-proderi', 'type' => 'nit', 'nit' => '900000001', 'name' => 'PROPIA SAS', 'services' => null, 'status' => 1, 'created_at' => $at, 'updated_at' => $at],
            ['id' => 'c-cliente', 'type' => 'nit', 'nit' => '900000002', 'name' => 'CLIENTE UNO', 'status' => 1, 'created_at' => $at, 'updated_at' => $at,
                'services' => json_encode(['Debida Diligencia' => '120000', 'Debida Diligencia Intensificada' => '250000'])],
        ]);

        $users = [
            ['u-root', 'c-proderi', 'root@example.test', 1],
            ['u-operador', 'c-proderi', 'operador@example.test', 1],
            ['u-cliente', 'c-cliente', 'cliente@example.test', 1],
            ['u-contador', 'c-proderi', 'contador@example.test', 1],
        ];
        foreach ($users as [$id, $company, $email, $status]) {
            $db->table('users')->insert(['id' => $id, 'company_id' => $company, 'name' => 'NOMBRE', 'lastname' => 'APELLIDO', 'email' => $email,
                'password' => '$2y$12$hashdepruebaquenoseusaparaentrar000000000000000000000', 'status' => $status, 'created_at' => $at, 'updated_at' => $at]);
        }
        $db->table('profiles')->insert(['id' => 'p-operador', 'user_id' => 'u-operador', 'workstation' => 'ANALISTA', 'signature_path' => 'signatures/f.png', 'created_at' => $at, 'updated_at' => $at]);

        $db->table('roles')->insert([
            ['uuid' => 'r-root', 'name' => 'Root', 'guard_name' => 'web'],
            ['uuid' => 'r-operador', 'name' => 'Operador', 'guard_name' => 'web'],
            ['uuid' => 'r-standard', 'name' => 'Standard', 'guard_name' => 'web'],
            ['uuid' => 'r-contador', 'name' => 'Contador', 'guard_name' => 'web'],
        ]);
        $db->table('model_has_roles')->insert([
            ['role_uuid' => 'r-root', 'model_type' => 'App\\Models\\User', 'model_uuid' => 'u-root'],
            ['role_uuid' => 'r-operador', 'model_type' => 'App\\Models\\User', 'model_uuid' => 'u-operador'],
            ['role_uuid' => 'r-standard', 'model_type' => 'App\\Models\\User', 'model_uuid' => 'u-cliente'],
            ['role_uuid' => 'r-contador', 'model_type' => 'App\\Models\\User', 'model_uuid' => 'u-contador'],
            ['role_uuid' => 'r-borrado', 'model_type' => 'App\\Models\\User', 'model_uuid' => 'u-cliente-borrado'],
        ]);
        $db->table('companies_model_user')->insert(['user_id' => 'u-operador', 'company_id' => 'c-cliente']);
        $db->table('counterparty_types')->insert(['id' => 'ct-proveedor', 'name' => 'Proveedor', 'label' => 'Proveedor (v1)', 'active' => 1, 'sort_order' => 1,
            'document_config' => json_encode(['Natural' => ['rut_file' => 'required']]), 'created_at' => $at, 'updated_at' => $at]);
        $db->table('user_counterparties')->insert(['id' => 'uc-1', 'user_id' => 'u-cliente', 'counterparty' => 'Cliente Ddi', 'created_at' => $at, 'updated_at' => $at]);

        $request = fn (string $id, array $values) => $db->table('service_requests')->insert([
            'id' => $id, 'user_id' => 'u-cliente', 'code' => 'OSR-'.$id, 'type_service' => 'Debida Diligencia', 'name_of_the_evaluated' => 'EVALUADO',
            'identification_number' => '1000000', 'status' => 'Pendiente', 'result' => 'Sin Definir', 'created_at' => $at, 'updated_at' => $at, ...$values,
        ]);

        // Formas de formats: {uuid: ruta} con 2 archivos, [rutas], "ruta" y null en el mismo objeto.
        $request('sr-1', [
            'status' => 'Realizado', 'result' => 'Favorable', 'is_pep' => 'Sí', 'user_operador_id' => 'u-operador', 'person_type' => 'Natural',
            'counterparty' => 'Cliente Ddi', 'date_end_service' => '2026-05-03 10:00:00', 'num_consult' => '123',
            'formats' => json_encode([
                'rut_file' => ['a1b2' => 'CONSULTORES/C/rut.pdf', 'c3d4' => 'CONSULTORES/C/rut-2.pdf'],
                'other_file' => 'CONSULTORES/C/otro.pdf',
                'ddi_additional_files' => ['CONSULTORES/C/ddi-1.pdf', 'CONSULTORES/C/ddi-2.pdf'],
                'vixor_file' => null,
            ]),
            'result_document' => json_encode(['CONSULTORES/C/informe-1.pdf', 'CONSULTORES/C/informe-2.pdf']),
            'members' => json_encode(['m-1' => ['name' => 'SOCIO', 'role' => 'accionista ', 'type_document' => 'NIT', 'identification_number' => '1']]),
        ]);
        // Formats como arreglo vacío (11 filas en producción), informe como ruta suelta, persona vacía, contraparte libre.
        $request('sr-2', [
            'status' => 'Rechazada', 'person_type' => '', 'counterparty' => 'Arrendador del local', 'is_pep' => null,
            'formats' => '[]', 'result_document' => 'CONSULTORES/C/informe.pdf', 'members' => '[]', 'operador_to_customer_comment' => 'Falta RUT',
        ]);
        // Contraparte con equivalencia configurada, members null y operador que ya no existe.
        $request('sr-3', ['counterparty' => 'Asesores Externos', 'members' => 'null', 'user_operador_id' => 'u-que-no-existe', 'custom_concept_document' => 'CONSULTORES/C/oficial.pdf']);

        $db->table('service_read_documents')->insert(['id' => 'rd-1', 'service_request_id' => 'sr-1', 'ip_address' => '10.0.0.1', 'browser' => 'Chrome', 'device' => 'Computador', 'created_at' => $at, 'updated_at' => $at]);

        $db->table('metting_documents')->insert(['id' => 7, 'code' => 'ACTA-7', 'name' => 'Comité', 'company_id' => 'c-proderi', 'user_id' => 'u-root', 'status_id' => 2, 'modality' => '', 'created_at' => $at, 'updated_at' => $at]);
        $db->table('assistants')->insert(['id' => 3, 'fullname' => 'ASISTENTE', 'position' => 'CARGO', 'email' => 'asistente@example.test', 'created_at' => $at, 'updated_at' => $at]);
        $db->table('assistant_metting_document')->insert(['id' => 11, 'assistant_id' => 3, 'metting_document_id' => 7, 'type' => 'Participante', 'approved' => 0, 'created_at' => $at, 'updated_at' => $at]);
        $db->table('metting_document_evidences')->insert(['id' => 5, 'metting_document_id' => 7, 'disk' => 's3', 'path' => 'actas/foto.jpg', 'created_at' => $at, 'updated_at' => $at]);

        // Categoría con otro ID que la sembrada en v2 (se empareja por nombre) y una que v2 no tiene.
        $db->table('support_categories')->insert([
            ['id' => 9, 'name' => 'Otro', 'active' => 1, 'first_response_hours' => 6, 'form_fields' => null, 'sort_order' => 9, 'created_at' => $at, 'updated_at' => $at],
            ['id' => 12, 'name' => 'Reportes', 'active' => 0, 'first_response_hours' => 4, 'form_fields' => null, 'sort_order' => 10, 'created_at' => $at, 'updated_at' => $at],
        ]);
        $db->table('support_settings')->insert(['id' => 1, 'key' => 'reopen_window_days', 'value' => '5', 'created_at' => $at, 'updated_at' => $at]);
        $db->table('support_canned_responses')->insert(['id' => 2, 'title' => 'Saludo', 'body' => 'Hola', 'active' => 1, 'created_by' => 'u-root', 'created_at' => $at, 'updated_at' => $at]);
        $db->table('support_tickets')->insert(['id' => 30, 'code' => 'TS-30', 'requester_id' => 'u-cliente', 'assigned_to' => 'u-operador', 'category_id' => 9,
            'priority' => 'medium', 'status' => 'resolved', 'subject' => 'No descarga', 'description' => 'Descripción del problema', 'extra_data' => null,
            'resolved_at' => $at, 'closes_at' => '2026-05-04 14:00:00', 'last_activity_at' => $at, 'created_at' => $at, 'updated_at' => $at]);
        $db->table('support_ticket_messages')->insert(['id' => 50, 'ticket_id' => 30, 'author_id' => 'u-operador', 'body' => 'Revisado', 'is_internal' => 0, 'created_at' => $at, 'updated_at' => $at]);
        $db->table('support_ticket_attachments')->insert(['id' => 60, 'ticket_id' => 30, 'message_id' => 50, 'uploaded_by' => 'u-operador', 'disk' => 'local',
            'path' => 'support/tickets/30/captura.png', 'original_name' => 'captura.png', 'mime' => 'image/png', 'size' => 10, 'created_at' => $at, 'updated_at' => $at]);
        $db->table('support_ticket_events')->insert(['id' => 70, 'ticket_id' => 30, 'actor_id' => 'u-operador', 'type' => 'resolved', 'from_value' => 'in_progress', 'to_value' => 'resolved', 'meta' => null, 'created_at' => $at]);
        $db->table('support_attention_log')->insert(['id' => 80, 'ticket_id' => 30, 'agent_id' => 'u-operador', 'category_id' => 9, 'priority' => 'medium',
            'minutes_to_first_response' => 30, 'minutes_to_resolution' => 120, 'first_response_sla_met' => 1, 'resolution_sla_met' => 1, 'reopened_count' => 0,
            'rating' => null, 'resolved_at' => $at, 'created_at' => $at, 'updated_at' => $at]);

        // Vista por cliente como las de producción (D10) y otra vista que no es por cliente.
        $db->table('companies')->insert(['id' => '11111111-2222-3333-4444-555555555555', 'type' => 'nit', 'nit' => '900000003', 'name' => 'CLIENTE CON VISTA',
            'status' => 1, 'created_at' => $at, 'updated_at' => $at]);
        $db->statement("CREATE VIEW view_service_cliente AS SELECT sr.* FROM service_requests sr JOIN users u ON sr.user_id = u.id WHERE (u.company_id = '11111111-2222-3333-4444-555555555555')");
        $db->statement('CREATE VIEW resumen_interno AS SELECT id FROM companies');

        $db->table('activity_log')->insert(['id' => 40, 'log_name' => 'default', 'description' => 'updated', 'subject_type' => 'App\\Models\\CompaniesModel', 'subject_id' => 'c-cliente',
            'event' => 'updated', 'causer_type' => 'App\\Models\\User', 'causer_id' => 'u-root',
            'properties' => json_encode(['attributes' => ['name' => 'CLIENTE UNO'], 'old' => ['name' => 'CLIENTE 1'], 'ip' => '10.0.0.2']), 'created_at' => $at, 'updated_at' => $at]);
    }
}
