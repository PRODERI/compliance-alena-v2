<?php

namespace App\Console\Commands;

use App\Legacy\LegacyVerifier;
use Illuminate\Console\Command;

/** Verifica que v2 tenga lo mismo que la copia de v1 (P7). Sale con código 1 si algo no cuadra. */
class LegacyVerify extends Command
{
    protected $signature = 'legacy:verify
                            {--sample=50 : Solicitudes a comparar campo a campo}
                            {--meetings=20 : Actas a comparar campo a campo}
                            {--check-files=0 : Archivos de muestra cuya existencia en el disco se comprueba}';

    protected $description = 'Compara los datos de v1 (conexión legacy) con los de v2.';

    public function handle(LegacyVerifier $verifier): int
    {
        $checks = $verifier->run((int) $this->option('sample'), (int) $this->option('meetings'), (int) $this->option('check-files'));

        $this->table(['Verificación', 'v1', 'v2', ''], array_map(
            fn (array $c) => [$c['check'], $c['v1'], $c['v2'], $c['ok'] ? 'OK' : 'NO CUADRA'],
            $checks,
        ));

        $failed = array_filter($checks, fn (array $c) => ! $c['ok']);

        if ($failed !== []) {
            $this->error(count($failed).' verificación(es) no cuadran.');

            return self::FAILURE;
        }

        $this->info('Todo cuadra.');

        return self::SUCCESS;
    }
}
