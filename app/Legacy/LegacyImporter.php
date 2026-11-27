<?php

namespace App\Legacy;

use App\Enums\MeetingSignatureStatus;
use App\Enums\Permission;
use App\Models\ClientDataView;
use App\Models\CounterpartyType;
use App\Models\Role;
use App\Models\User;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use stdClass;

/**
 * Importa la base de v1 a v2 (P7). Idempotente: cada etapa hace upsert por ID y reemplaza por completo
 * los documentos y miembros de cada solicitud, así que se puede correr varias veces. Lee de una COPIA de
 * v1 (conexión legacy) y nunca escribe en ella. Los archivos no se mueven: se registran sus rutas.
 *
 * Etapas, en orden de dependencias: companies, counterparty_types, users, service_requests,
 * document_reads, meetings, activity, support, client_views.
 */
class LegacyImporter
{
    public const STAGES = ['companies', 'counterparty_types', 'users', 'service_requests', 'document_reads', 'meetings', 'activity', 'support', 'client_views'];

    /** Tablas de soporte que pasan tal cual (mismas columnas en v1 y v2), en orden de dependencias. */
    private const SUPPORT_TABLES = [
        'support_settings', 'support_canned_responses', 'support_tickets', 'support_ticket_messages',
        'support_ticket_attachments', 'support_ticket_events', 'support_attention_log',
    ];

    private Report $report;

    private int $chunk;

    /** @var array<string, string>|null nombre en minúsculas → nombre del catálogo */
    private ?array $counterparties = null;

    public function __construct(private LegacyJson $json) {}

    /** @param  list<string>  $only */
    public function run(array $only = [], ?int $chunk = null): Report
    {
        $this->report = new Report;
        $this->chunk = $chunk ?? (int) config('legacy.chunk');

        foreach (self::STAGES as $stage) {
            if ($only === [] || in_array($stage, $only, true)) {
                $this->{'import'.str_replace('_', '', ucwords($stage, '_'))}();
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $this->report;
    }

    private function importCompanies(): void
    {
        $this->each('companies', 'id', function (Collection $rows): void {
            DB::table('companies')->upsert($rows->map(fn (stdClass $r) => [
                'id' => $r->id,
                'identification_type' => $r->type,
                'nit' => $r->nit,
                'name' => $r->name,
                'email' => $r->email,
                'phone' => $r->phone,
                'address' => $r->address,
                'country' => $r->country,
                'city' => $r->city,
                'billing_time' => $r->billing_time,
                'payment_days' => $r->payment_days,
                'contract' => $r->contract,
                'is_active' => (int) $r->status === 1,
                'created_at' => $r->created_at,
                'updated_at' => $r->updated_at,
            ])->all(), ['id']);
            $this->report->written('companies', $rows->count());

            // companies.services {servicio: tarifa} → company_services (hallazgo H2).
            DB::table('company_services')->whereIn('company_id', $rows->pluck('id'))->delete();
            $services = $rows->flatMap(function (stdClass $r) {
                $decoded = json_decode((string) $r->services, true);

                return collect(is_array($decoded) && ! array_is_list($decoded) ? $decoded : [])
                    ->map(fn ($price, $type) => [
                        'company_id' => $r->id,
                        'service_type' => (string) $type,
                        'price' => is_numeric($price) ? $price : null,
                        'created_at' => $r->created_at,
                        'updated_at' => $r->updated_at,
                    ])->values();
            });
            DB::table('company_services')->insert($services->all());
            $this->report->written('company_services', $services->count());
        });
    }

    /** Catálogo de producción (16 tipos). Conserva service_types y requires_detail de v2 para los conocidos. */
    private function importCounterpartyTypes(): void
    {
        $this->each('counterparty_types', 'id', function (Collection $rows): void {
            foreach ($rows as $r) {
                $existing = CounterpartyType::query()->where('name', $r->name)->first();
                $values = [
                    'label' => $r->label,
                    'is_active' => (bool) $r->active,
                    'sort_order' => (int) $r->sort_order,
                    'document_config' => json_decode((string) $r->document_config, true) ?: [],
                ];

                $existing
                    ? $existing->update($values)
                    : CounterpartyType::query()->forceCreate(['id' => $r->id, 'name' => $r->name, ...$values]);
                $this->report->written('counterparty_types');
            }
        });

        $this->counterparties = null;
    }

    private function importUsers(): void
    {
        $this->each('users', 'id', function (Collection $rows): void {
            DB::table('users')->upsert($rows->map(fn (stdClass $r) => [
                'id' => $r->id,
                'company_id' => $r->company_id,
                'name' => $r->name,
                'lastname' => $r->lastname,
                'email' => $r->email,
                'email_verified_at' => $r->email_verified_at,
                'password' => $r->password,
                'remember_token' => $r->remember_token,
                'profile_photo_path' => $r->profile_photo_path,
                'is_active' => (int) $r->status === 1,
                'can_view_all_actas' => (bool) $r->can_view_all_actas,
                'created_at' => $r->created_at,
                'updated_at' => $r->updated_at,
            ])->all(), ['id']);
            $this->report->written('users', $rows->count());
        });

        $this->each('profiles', 'id', function (Collection $rows): void {
            DB::table('profiles')->upsert($rows->map(fn (stdClass $r) => collect((array) $r)->only([
                'id', 'user_id', 'workstation', 'department', 'mobile', 'signature_path', 'created_at', 'updated_at',
            ])->all())->all(), ['id']);
            $this->report->written('profiles', $rows->count());
        });

        $this->importRoleAssignments();

        $this->each('companies_model_user', 'id', function (Collection $rows): void {
            $users = DB::table('users')->whereIn('id', $rows->pluck('user_id'))->pluck('id')->flip();
            $valid = $rows->filter(fn (stdClass $r) => isset($users[$r->user_id]));
            DB::table('company_user')->upsert($valid->map(fn (stdClass $r) => ['id' => $r->id, 'user_id' => $r->user_id, 'company_id' => $r->company_id])->all(), ['id']);
            $this->report->written('company_user', $valid->count());
        });

        $this->each('user_counterparties', 'id', function (Collection $rows): void {
            DB::table('user_counterparties')->upsert($rows->map(fn (stdClass $r) => [
                'id' => $r->id,
                'user_id' => $r->user_id,
                'counterparty' => $this->counterparty($r->counterparty)['counterparty'] ?? $r->counterparty,
                'created_at' => $r->created_at,
                'updated_at' => $r->updated_at,
            ])->unique(fn (array $row) => $row['user_id'].'|'.$row['counterparty'])->values()->all(), ['id']);
            $this->report->written('user_counterparties', $rows->count());
        });

        // La empresa de quienes tienen el permiso root (PRODERI) es la propia: no aparece en Clientes.
        $internal = User::permission(Permission::Root->value)->distinct()->pluck('company_id');
        DB::table('companies')->whereIn('id', $internal)->update(['is_internal' => true]);
        $this->report->warn('users', 'Empresas marcadas como propias (confirmar): '.$internal->count());
    }

    /**
     * Asignaciones usuario → rol por NOMBRE de rol. Los roles que no existen en v2 (Contador, Administrativo,
     * Cliente, Management) no se migran; un usuario sin ningún rol válido queda inactivo y se reporta.
     */
    private function importRoleAssignments(): void
    {
        $legacy = $this->legacy();
        $roles = Role::query()->pluck('id', 'name');
        $userModel = (new User)->getMorphClass();

        $assignments = $legacy->table('model_has_roles as mr')
            ->leftJoin('roles as r', 'r.uuid', '=', 'mr.role_uuid')
            ->get(['mr.model_uuid as user_id', 'r.name as role']);

        $known = DB::table('users')->whereIn('id', $assignments->pluck('user_id')->unique())->pluck('id')->flip();

        foreach ($assignments->groupBy('user_id') as $userId => $rows) {
            $this->report->read('roles', $rows->count());

            if (! isset($known[$userId]) || $rows->every(fn (stdClass $r) => $r->role === null)) {
                $this->report->skipped('roles', "Asignación huérfana (usuario o rol inexistente): {$userId}");

                continue;
            }

            $ids = $rows->pluck('role')->filter()->map(fn (string $name) => $roles[$name] ?? null)->filter()->unique();

            DB::table('model_has_roles')->where('model_type', $userModel)->where('model_id', $userId)->delete();
            DB::table('model_has_roles')->insert($ids->map(fn (int $id) => ['role_id' => $id, 'model_type' => $userModel, 'model_id' => $userId])->values()->all());

            if ($ids->isEmpty()) {
                DB::table('users')->where('id', $userId)->update(['is_active' => false]);
                $this->report->warn('roles', "Usuario sin roles válidos en v2 (queda inactivo): {$userId} (".$rows->pluck('role')->filter()->implode(', ').')');
            }

            $this->report->written('roles', $ids->count());
        }
    }

    private function importServiceRequests(): void
    {
        $disk = (string) config('legacy.documents_disk');

        $this->each('service_requests', 'id', function (Collection $rows) use ($disk): void {
            $users = DB::table('users')->whereIn('id', $rows->pluck('user_id')->merge($rows->pluck('user_operador_id'))->filter()->unique())->pluck('id')->flip();
            $valid = $rows->filter(function (stdClass $r) use ($users) {
                if (! isset($users[$r->user_id])) {
                    $this->report->skipped('service_requests', "Solicitud sin usuario creador en v2: {$r->code}");

                    return false;
                }

                return true;
            });

            DB::table('service_requests')->upsert($valid->map(function (stdClass $r) use ($users) {
                $counterparty = $this->counterparty($r->counterparty);

                return [
                    'id' => $r->id,
                    'user_id' => $r->user_id,
                    'user_operador_id' => $r->user_operador_id && isset($users[$r->user_operador_id]) ? $r->user_operador_id : null,
                    'code' => $r->code,
                    'type_service' => $r->type_service,
                    'name_of_the_evaluated' => $r->name_of_the_evaluated,
                    'identification_number' => $r->identification_number,
                    'type_document' => $this->blank($r->type_document),
                    'person_type' => $this->blank($r->person_type),
                    'counterparty' => $counterparty['counterparty'] ?? null,
                    'counterparty_detail' => $counterparty['detail'] ?? null,
                    'workstation' => $r->workstation,
                    'phone_1' => $r->phone_1,
                    'phone_2' => $r->phone_2,
                    'address' => $r->address,
                    'city' => $r->city,
                    'customer_comment' => $r->customer_comment,
                    'operador_comment' => $r->operador_comment,
                    'operador_to_customer_comment' => $r->operador_to_customer_comment,
                    'observacion' => $r->observacion,
                    'ai_response' => $r->ai_response,
                    'ai_response_status' => $this->blank($r->ai_response_status),
                    'result' => $this->blank($r->result),
                    'is_pep' => match ($r->is_pep) {
                        'Sí' => true, 'No' => false, default => null
                    },
                    'status' => $r->status,
                    'intensified_at' => $r->intensified_at,
                    'intensified_reason' => $r->intensified_reason,
                    'ddi_requested_docs' => $r->ddi_requested_docs,
                    'ddi_docs_uploaded_at' => $r->ddi_docs_uploaded_at,
                    'date_end_service' => $r->date_end_service,
                    'contact_person_name' => $r->contact_person_name,
                    'contact_person_position' => $r->contact_person_position,
                    'contact_person_email' => $r->contact_person_email,
                    'num_consult' => $r->num_consult,
                    'created_at' => $r->created_at,
                    'updated_at' => $r->updated_at,
                ];
            })->values()->all(), ['id']);
            $this->report->written('service_requests', $valid->count());

            $ids = $valid->pluck('id');
            DB::table('service_request_documents')->whereIn('service_request_id', $ids)->delete();
            DB::table('service_request_members')->whereIn('service_request_id', $ids)->delete();

            $documents = $valid->flatMap(fn (stdClass $r) => collect($this->json->documents($r->formats, $r->result_document, $r->concept_document, $r->custom_concept_document))
                ->map(fn (array $file) => [
                    ...$file,
                    'service_request_id' => $r->id,
                    'disk' => $disk,
                    'original_name' => basename($file['path']),
                    'created_at' => $r->created_at,
                    'updated_at' => $r->updated_at,
                ]));
            foreach ($documents->chunk(500) as $batch) {
                DB::table('service_request_documents')->insert($batch->values()->all());
            }
            $this->report->written('service_request_documents', $documents->count());

            $members = $valid->flatMap(fn (stdClass $r) => collect($this->json->members($r->members))
                ->map(fn (array $m) => [...$m, 'service_request_id' => $r->id, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at]));
            DB::table('service_request_members')->insert($members->values()->all());
            $this->report->written('service_request_members', $members->count());
        });
    }

    private function importDocumentReads(): void
    {
        $this->each('service_read_documents', 'id', function (Collection $rows): void {
            $requests = DB::table('service_requests')->whereIn('id', $rows->pluck('service_request_id'))->pluck('id')->flip();
            $valid = $rows->filter(fn (stdClass $r) => isset($requests[$r->service_request_id]));
            DB::table('document_reads')->upsert($valid->map(fn (stdClass $r) => collect((array) $r)->only([
                'id', 'service_request_id', 'ip_address', 'browser', 'device', 'created_at', 'updated_at',
            ])->all())->values()->all(), ['id']);
            $this->report->written('document_reads', $valid->count());
        });
    }

    /** Actas: mismos IDs y códigos; tablas renombradas (D8); status_id → signature_status (1, 2, 3). */
    private function importMeetings(): void
    {
        $this->each('metting_documents', 'id', function (Collection $rows): void {
            DB::table('meeting_documents')->upsert($rows->map(fn (stdClass $r) => [
                'id' => $r->id,
                'code' => $r->code,
                'name' => $r->name,
                'date' => $r->date,
                'date_start' => $r->date_start,
                'date_end' => $r->date_end,
                'modality' => $this->blank($r->modality),
                'objective' => $r->objective,
                'work_schedule' => $r->work_schedule,
                'performed_activities' => $r->performed_activities,
                'conclusions_and_commitments' => $r->conclusions_and_commitments,
                'company_id' => $r->company_id,
                'user_id' => $r->user_id,
                'signature_status' => MeetingSignatureStatus::tryFrom((int) $r->status_id)->value ?? MeetingSignatureStatus::NoneSigned->value,
                'created_at' => $r->created_at,
                'updated_at' => $r->updated_at,
            ])->all(), ['id']);
            $this->report->written('meeting_documents', $rows->count());
        });

        $this->each('assistants', 'id', function (Collection $rows): void {
            DB::table('meeting_assistants')->upsert($rows->map(fn (stdClass $r) => (array) $r)->all(), ['id']);
            $this->report->written('meeting_assistants', $rows->count());
        });

        $this->each('assistant_metting_document', 'id', function (Collection $rows): void {
            DB::table('meeting_signatures')->upsert($rows->map(fn (stdClass $r) => [
                'id' => $r->id,
                'meeting_assistant_id' => $r->assistant_id,
                'meeting_document_id' => $r->metting_document_id,
                'type' => $r->type,
                'approved' => $r->approved === null ? null : (bool) $r->approved,
                'ip_address' => $r->ip_address,
                'browser' => $r->browser,
                'device' => $r->device,
                'comment' => $r->comment,
                'approval_date' => $r->approval_date,
                'created_at' => $r->created_at,
                'updated_at' => $r->updated_at,
            ])->all(), ['id']);
            $this->report->written('meeting_signatures', $rows->count());
        });

        $this->each('metting_document_evidences', 'id', function (Collection $rows): void {
            DB::table('meeting_evidences')->upsert($rows->map(fn (stdClass $r) => [
                'id' => $r->id,
                'meeting_document_id' => $r->metting_document_id,
                'disk' => $r->disk,
                'path' => $r->path,
                'original_name' => $r->original_name,
                'uploaded_by' => $r->uploaded_by,
                'created_at' => $r->created_at,
                'updated_at' => $r->updated_at,
            ])->all(), ['id']);
            $this->report->written('meeting_evidences', $rows->count());
        });
    }

    /** activitylog: properties {attributes, old} de v1 → attribute_changes de v5; clases de v1 → v2. */
    private function importActivity(): void
    {
        $map = (array) config('legacy.model_map');

        $this->each('activity_log', 'id', function (Collection $rows) use ($map): void {
            DB::table('activity_log')->upsert($rows->map(function (stdClass $r) use ($map) {
                $properties = (array) (json_decode((string) $r->properties, true) ?: []);
                $changes = array_intersect_key($properties, array_flip(['attributes', 'old']));

                return [
                    'id' => $r->id,
                    'log_name' => $r->log_name,
                    'description' => $r->description,
                    'subject_type' => $r->subject_type ? ($map[$r->subject_type] ?? $r->subject_type) : null,
                    'subject_id' => $r->subject_id,
                    'event' => $r->event,
                    'causer_type' => $r->causer_type ? ($map[$r->causer_type] ?? $r->causer_type) : null,
                    'causer_id' => $r->causer_id,
                    'attribute_changes' => $changes === [] ? null : json_encode($changes, JSON_UNESCAPED_UNICODE),
                    'properties' => json_encode((object) array_diff_key($properties, $changes), JSON_UNESCAPED_UNICODE),
                    'created_at' => $r->created_at,
                    'updated_at' => $r->updated_at,
                ];
            })->all(), ['id']);
            $this->report->written('activity_log', $rows->count());
        });
    }

    /**
     * Módulo de soporte: el esquema de v2 es el mismo de v1, así que las filas pasan tal cual conservando IDs.
     * Las categorías se emparejan por nombre (el seeder de v2 crea las mismas) y los tickets y la tabla de
     * control se reescriben con el ID de v2. Los adjuntos de v1 están en su disco local: una persona los
     * copia y LEGACY_SUPPORT_ATTACHMENTS_DISK indica dónde quedaron.
     */
    private function importSupport(): void
    {
        $categories = [];
        $this->each('support_categories', 'id', function (Collection $rows) use (&$categories): void {
            foreach ($rows as $r) {
                $values = [
                    'active' => (bool) $r->active,
                    'first_response_hours' => (int) $r->first_response_hours,
                    'form_fields' => $r->form_fields,
                    'sort_order' => (int) $r->sort_order,
                    'updated_at' => $r->updated_at,
                ];
                $existing = DB::table('support_categories')->where('name', $r->name)->value('id');
                $free = ! DB::table('support_categories')->where('id', $r->id)->exists();

                if ($existing !== null) {
                    DB::table('support_categories')->where('id', $existing)->update($values);
                    $categories[$r->id] = (int) $existing;
                } else {
                    $categories[$r->id] = (int) DB::table('support_categories')->insertGetId(
                        ($free ? ['id' => $r->id] : []) + ['name' => $r->name, 'created_at' => $r->created_at, ...$values]
                    );
                }
                $this->report->written('support_categories');
            }
        });

        $disk = config('legacy.support_attachments_disk');

        foreach (self::SUPPORT_TABLES as $table) {
            $this->each($table, 'id', function (Collection $rows) use ($table, $categories, $disk): void {
                DB::table($table)->upsert($rows->map(function (stdClass $r) use ($table, $categories, $disk) {
                    $row = (array) $r;
                    if (array_key_exists('category_id', $row)) {
                        $row['category_id'] = $categories[$row['category_id']] ?? $row['category_id'];
                    }
                    if ($table === 'support_ticket_attachments' && filled($disk)) {
                        $row['disk'] = $disk;
                    }
                    if ($table === 'support_settings') {
                        unset($row['id']);
                    }

                    return $row;
                })->all(), $table === 'support_settings' ? ['key'] : ['id']);
                $this->report->written($table, $rows->count());
            });
        }
    }

    /**
     * Vistas por cliente (D10, P12): en v1 existen solo en la base (no en el código). Se lee de cada vista
     * su nombre y la empresa de su filtro (`company_id` = '…') y se registra en client_data_views. Las vistas
     * se crean después con `client-views:sync`, que también corre al final de cada `migrate`.
     */
    private function importClientViews(): void
    {
        /** @var Connection $legacy */
        $legacy = $this->legacy();
        $views = $legacy->getDriverName() === 'mysql'
            ? $legacy->table('information_schema.views')->where('table_schema', $legacy->getDatabaseName())
                ->get(['table_name as name', 'view_definition as definition'])
            : $legacy->table('sqlite_master')->where('type', 'view')->get(['name', 'sql as definition']);

        foreach ($views as $view) {
            $this->report->read('client_views');
            $name = (string) $view->name;
            $companyId = preg_match("/company_id`?\\s*=\\s*'([0-9a-fA-F-]{36})'/", (string) $view->definition, $m) === 1 ? $m[1] : null;

            if (preg_match(ClientDataView::NAME_PATTERN, $name) !== 1 || $companyId === null) {
                $this->report->skipped('client_views', "Vista {$name}: no tiene el formato de las vistas por cliente; revisar a mano.");

                continue;
            }
            if (! DB::table('companies')->where('id', $companyId)->exists()) {
                $this->report->skipped('client_views', "Vista {$name}: su empresa no existe en v2.");

                continue;
            }

            ClientDataView::query()->updateOrCreate(['view_name' => $name], ['company_id' => $companyId, 'is_active' => true]);
            $this->report->written('client_views');
        }
    }

    /**
     * Contraparte de v1 → nombre del catálogo (sin distinguir mayúsculas, con las equivalencias de
     * config/legacy.php). Lo que no coincide queda como la contraparte de respaldo con el texto original.
     *
     * @return array{counterparty: string, detail: ?string}|null
     */
    private function counterparty(?string $value): ?array
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $this->counterparties ??= CounterpartyType::query()->pluck('name')
            ->mapWithKeys(fn (string $name) => [mb_strtolower($name) => $name])
            ->merge(collect((array) config('legacy.counterparty_aliases'))->mapWithKeys(fn ($name, $alias) => [mb_strtolower((string) $alias) => $name]))
            ->all();

        $name = $this->counterparties[mb_strtolower($value)] ?? null;

        return $name !== null
            ? ['counterparty' => $name, 'detail' => null]
            : ['counterparty' => (string) config('legacy.counterparty_fallback'), 'detail' => mb_substr($value, 0, 255)];
    }

    /**
     * Recorre una tabla de v1 por lotes ordenados por su clave.
     *
     * @param  Closure(Collection<int, stdClass>): void  $handle
     */
    private function each(string $table, string $key, Closure $handle): void
    {
        $this->legacy()->table($table)->orderBy($key)->chunk($this->chunk, function (Collection $rows) use ($table, $handle): void {
            /** @var Collection<int, stdClass> $rows */
            $this->report->read($table, $rows->count());
            DB::transaction(fn () => $handle($rows));
        });
    }

    private function legacy(): ConnectionInterface
    {
        return DB::connection((string) config('legacy.connection'));
    }

    private function blank(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : $value;
    }
}
