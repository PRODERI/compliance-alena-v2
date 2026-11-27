<?php

namespace App\Console\Commands;

use App\Legacy\LegacyImporter;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Migra los datos de una COPIA de la base de v1 a v2 (P7). Idempotente. Lo ejecuta una persona en el corte. */
class LegacyImport extends Command
{
    protected $signature = 'legacy:import
                            {--only=* : Etapas a correr (companies, counterparty_types, users, service_requests, document_reads, meetings, activity)}
                            {--dry-run : Corre todo dentro de una transacción y la deshace al final}
                            {--chunk= : Filas por lote}';

    protected $description = 'Importa los datos de v1 (conexión legacy) a v2.';

    public function handle(LegacyImporter $importer): int
    {
        $only = array_values(array_filter((array) $this->option('only')));
        $unknown = array_diff($only, LegacyImporter::STAGES);

        if ($unknown !== []) {
            $this->error('Etapas desconocidas: '.implode(', ', $unknown));

            return self::FAILURE;
        }

        $this->call('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]);

        $dryRun = (bool) $this->option('dry-run');
        $dryRun && DB::beginTransaction();

        try {
            $report = $importer->run($only, $this->option('chunk') ? (int) $this->option('chunk') : null);
        } catch (Throwable $e) {
            $dryRun && DB::rollBack();

            throw $e;
        }

        $dryRun && DB::rollBack();

        $this->table(['Etapa', 'Leídas', 'Escritas', 'Omitidas'], collect($report->stages)
            ->map(fn (array $s, string $stage) => [$stage, $s['read'], $s['written'], $s['skipped']])->values()->all());

        foreach ($report->warnings as $stage => $warnings) {
            $this->warn("[{$stage}] ".count($warnings).' aviso(s):');
            foreach (array_slice($warnings, 0, 20) as $warning) {
                $this->line("  - {$warning}");
            }
            if (count($warnings) > 20) {
                $this->line('  … y '.(count($warnings) - 20).' más.');
            }
        }

        $this->info($dryRun ? 'Ensayo terminado: no se guardó nada.' : 'Importación terminada. Ejecute legacy:verify.');

        return self::SUCCESS;
    }
}
