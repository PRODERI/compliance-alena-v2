<?php

namespace Database\Seeders;

use App\Models\Support\Category;
use Illuminate\Database\Seeder;

/**
 * Categorías iniciales de soporte (v1: Support/SupportSeeder). Solo crea las que faltan: no pisa lo que se
 * configure desde Soporte → Categorías. Los permisos support.* los crea RolesAndPermissionsSeeder.
 */
class SupportCategorySeeder extends Seeder
{
    public function run(): void
    {
        /** @var list<array{name: string, first_response_hours: int, form_fields: list<array<string, mixed>>|null}> $categories */
        $categories = json_decode((string) file_get_contents(database_path('seeders/data/support_categories.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach ($categories as $order => $category) {
            Category::firstOrCreate(['name' => $category['name']], $category + ['active' => true, 'sort_order' => $order]);
        }
    }
}
