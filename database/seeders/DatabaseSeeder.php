<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Solo catálogos. Los usuarios y empresas reales llegan por el ETL (P7); para desarrollo
     * local, crear datos con las factories desde tinker o un seeder no commiteado.
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            CounterpartyTypeSeeder::class,
        ]);
    }
}
