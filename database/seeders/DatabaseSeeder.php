<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Solo configuración inicial (roles, catálogos). Todos los seeders son idempotentes y no pisan
     * lo editado desde la aplicación. Usuarios y empresas reales llegan por el ETL (P7).
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            CatalogSeeder::class,
            CounterpartyTypeSeeder::class,
            SupportCategorySeeder::class,
            AssistantSectionSeeder::class,
        ]);
    }
}
