<?php

namespace Database\Seeders;

use App\Enums\Catalog;
use App\Models\CatalogItem;
use Illuminate\Database\Seeder;

/**
 * Valores iniciales de los catálogos (los de producción y las reglas que v1 tenía escritas en el código).
 * Solo crea lo que falta: no pisa lo que se haya editado desde la aplicación.
 */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array<string, list<array<string, mixed>>> $catalogs */
        $catalogs = json_decode((string) file_get_contents(database_path('seeders/data/catalogs.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach ($catalogs as $catalog => $items) {
            Catalog::from($catalog);

            foreach ($items as $item) {
                CatalogItem::firstOrCreate(['catalog' => $catalog, 'value' => $item['value']], $item);
            }
        }
    }
}
