<?php

namespace Database\Seeders;

use App\Models\Assistant\Section;
use Illuminate\Database\Seeder;

/**
 * Manual inicial del asistente (data/assistant_sections.json). Solo crea las secciones que faltan: no pisa
 * lo que Root ajuste desde Configuración → Manual del asistente.
 */
class AssistantSectionSeeder extends Seeder
{
    public function run(): void
    {
        /** @var list<array{title: string, permission: string|null, body: string}> $sections */
        $sections = json_decode((string) file_get_contents(database_path('seeders/data/assistant_sections.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach ($sections as $order => $section) {
            Section::firstOrCreate(['title' => $section['title']], $section + ['sort_order' => ($order + 1) * 10, 'is_active' => true]);
        }
    }
}
