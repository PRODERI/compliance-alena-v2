<?php

namespace App\Console\Commands;

use App\Services\ClientViews\ClientViewSync;
use Illuminate\Console\Command;

/** (Re)crea las vistas de datos por cliente (D10, P12). Corre solo tras cada `migrate`; también a mano. */
class ClientViewsSync extends Command
{
    protected $signature = 'client-views:sync';

    protected $description = 'Crea o actualiza las vistas de datos por cliente registradas en client_data_views.';

    public function handle(ClientViewSync $sync): int
    {
        if (! $sync->supported()) {
            $this->warn('Las vistas por cliente solo se crean en MySQL; no se hizo nada.');

            return self::SUCCESS;
        }

        $result = $sync->sync();

        foreach ($result['created'] as $name) {
            $this->line("Vista {$name}: creada o actualizada.");
        }
        foreach ($result['dropped'] as $name) {
            $this->line("Vista {$name}: inactiva, se quitó.");
        }

        $this->info(count($result['created']).' vista(s) activa(s).');

        return self::SUCCESS;
    }
}
