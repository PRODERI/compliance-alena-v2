<?php

namespace Database\Seeders;

use App\Models\CounterpartyType;
use Illuminate\Database\Seeder;

/**
 * Catálogo de tipos de contraparte tomado de producción (16 tipos, inventario P1). Solo crea los que
 * faltan: no pisa la configuración que Root haya cambiado desde la aplicación.
 */
class CounterpartyTypeSeeder extends Seeder
{
    public function run(): void
    {
        /** @var list<array{name: string, label: string, is_active: bool, sort_order: int, document_config: array<string, array<string, string>>, service_types: list<string>|null, requires_detail: bool, legal_representative_person_types: list<string>|null}> $types */
        $types = json_decode((string) file_get_contents(database_path('seeders/data/counterparty_types.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach ($types as $type) {
            CounterpartyType::firstOrCreate(['name' => $type['name']], $type);
        }
    }
}
