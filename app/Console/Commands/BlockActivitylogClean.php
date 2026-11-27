<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Reemplaza el activitylog:clean de spatie (igual que en v1): el historial de cambios es
 * evidencia de auditoría y no debe borrarse desde la consola.
 */
class BlockActivitylogClean extends Command
{
    protected $signature = 'activitylog:clean
                            {log? : No se usa.}
                            {--days= : No se usa.}
                            {--force : No se usa.}';

    protected $description = 'Deshabilitado: el historial de cambios no se borra.';

    public function handle(): int
    {
        $this->error('activitylog:clean está deshabilitado: el historial de cambios no se borra.');

        return self::FAILURE;
    }
}
