<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use stdClass;

/**
 * Anonimiza una COPIA de la base para staging (D9, P10): nombres, documentos de identidad, correos, teléfonos,
 * direcciones, textos libres y rutas de archivos se reemplazan por valores de prueba. Conserva IDs, códigos,
 * estados, fechas y relaciones, que es lo que se prueba. Nunca corre en producción y pide escribir el nombre
 * de la base para confirmar.
 */
class StagingAnonymize extends Command
{
    protected $signature = 'staging:anonymize {--database= : Nombre de la base conectada, para confirmar}';

    protected $description = 'Reemplaza los datos personales de una copia de la base por datos de prueba (solo staging).';

    /**
     * Columnas por tabla y cómo se reemplazan: 'name' (texto con el número de fila), 'id_number', 'email', 'ip',
     * 'phone', 'text' (texto genérico), 'path' (ruta de archivo de prueba), 'null'.
     *
     * @var array<string, array<string, string>>
     */
    private const COLUMNS = [
        'companies' => ['name' => 'name', 'nit' => 'id_number', 'email' => 'email', 'phone' => 'phone', 'address' => 'text', 'contract' => 'null'],
        'users' => ['name' => 'name', 'lastname' => 'name', 'email' => 'email', 'profile_photo_path' => 'null', 'remember_token' => 'null',
            'app_authentication_secret' => 'null', 'app_authentication_recovery_codes' => 'null'],
        'profiles' => ['mobile' => 'phone', 'signature_path' => 'null'],
        'service_requests' => ['name_of_the_evaluated' => 'name', 'identification_number' => 'id_number', 'phone_1' => 'phone', 'phone_2' => 'phone',
            'address' => 'text', 'customer_comment' => 'text', 'operador_comment' => 'text', 'operador_to_customer_comment' => 'text',
            'observacion' => 'text', 'ai_response' => 'null', 'intensified_reason' => 'text', 'ddi_requested_docs' => 'text',
            'contact_person_name' => 'name', 'contact_person_email' => 'email', 'counterparty_detail' => 'text', 'num_consult' => 'null'],
        'service_request_documents' => ['path' => 'path', 'original_name' => 'path'],
        'service_request_members' => ['name' => 'name', 'identification_number' => 'id_number'],
        'document_reads' => ['ip_address' => 'ip'],
        'meeting_documents' => ['name' => 'name', 'objective' => 'text', 'work_schedule' => 'text', 'performed_activities' => 'text', 'conclusions_and_commitments' => 'text'],
        'meeting_assistants' => ['fullname' => 'name', 'email' => 'email'],
        'meeting_signatures' => ['ip_address' => 'ip', 'comment' => 'text'],
        'meeting_evidences' => ['path' => 'path', 'original_name' => 'path'],
        'support_tickets' => ['subject' => 'name', 'description' => 'text', 'extra_data' => 'null', 'rating_comment' => 'text'],
        'support_ticket_messages' => ['body' => 'text'],
        'support_ticket_attachments' => ['path' => 'path', 'original_name' => 'path'],
        'client_data_views' => ['notes' => 'null'],
        // El historial conserva quién hizo qué y cuándo, sin los valores anteriores y nuevos.
        'activity_log' => ['attribute_changes' => 'null', 'properties' => 'empty_json'],
    ];

    /** Tablas que se vacían: sesiones, tokens y colas. */
    private const TRUNCATE = ['sessions', 'password_reset_tokens', 'jobs', 'failed_jobs'];

    public function handle(): int
    {
        $database = (string) DB::connection()->getDatabaseName();

        if (app()->isProduction()) {
            $this->error('No se puede anonimizar en producción.');

            return self::FAILURE;
        }
        if ($this->option('database') !== $database) {
            $this->error("Para confirmar, pase --database={$database}. Esto reemplaza los datos personales de esa base.");

            return self::FAILURE;
        }

        $plain = (string) config('security.staging_password');
        if (mb_strlen($plain) < 12) {
            $this->error('Defina STAGING_PASSWORD (mínimo 12 caracteres): será la contraseña de todos los usuarios de staging.');

            return self::FAILURE;
        }
        $password = Hash::make($plain);

        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $columns = array_filter($columns, fn (string $type, string $column) => Schema::hasColumn($table, $column), ARRAY_FILTER_USE_BOTH);
            $count = $this->anonymize($table, $columns, $table === 'users' ? ['password' => $password] : []);
            $this->line("{$table}: {$count} fila(s).");
        }

        foreach (self::TRUNCATE as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->delete();
            }
        }

        $this->info('Listo. Todos los usuarios quedaron con la misma contraseña de staging (STAGING_PASSWORD).');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string>  $columns
     * @param  array<string, string>  $fixed
     */
    private function anonymize(string $table, array $columns, array $fixed): int
    {
        $count = 0;
        $key = Schema::hasColumn($table, 'id') ? 'id' : null;
        if ($key === null || $columns === []) {
            return 0;
        }

        DB::table($table)->orderBy($key)->chunk(500, function ($rows) use ($table, $columns, $fixed, $key, &$count) {
            DB::transaction(function () use ($rows, $table, $columns, $fixed, $key, &$count) {
                foreach ($rows as $row) {
                    /** @var stdClass $row */
                    $count++;
                    $values = $fixed;
                    foreach ($columns as $column => $type) {
                        $values[$column] = $row->{$column} === null && $type !== 'empty_json' ? null : $this->fake($type, $column, $count);
                    }
                    DB::table($table)->where($key, $row->{$key})->update($values);
                }
            });
        });

        return $count;
    }

    private function fake(string $type, string $column, int $n): ?string
    {
        return match ($type) {
            'name' => ucfirst(str_replace('_', ' ', $column))." {$n}",
            'id_number' => (string) (1000000000 + $n),
            'email' => "usuario{$n}@example.test",
            'phone' => '300'.str_pad((string) $n, 7, '0', STR_PAD_LEFT),
            'text' => "Texto de prueba {$n}.",
            'path' => "staging/archivo-{$n}.pdf",
            'empty_json' => '{}',
            'ip' => '0.0.0.0',
            default => null,
        };
    }
}
