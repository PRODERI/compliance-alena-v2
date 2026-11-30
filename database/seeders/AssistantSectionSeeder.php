<?php

namespace Database\Seeders;

use App\Models\Assistant\Section;
use Illuminate\Database\Seeder;

/**
 * Manual inicial del asistente (data/assistant_sections.json). Solo crea las secciones que faltan: no pisa
 * lo que Root ajuste desde Configuración → Manual del asistente. Los videos guía se agregan a las secciones que
 * todavía no tienen la lista (null); si Root ya la editó, aunque la haya dejado vacía, se respeta.
 */
class AssistantSectionSeeder extends Seeder
{
    public function run(): void
    {
        /** @var list<array{title: string, permission: string|null, body: string, videos?: list<array{title: string, path: string}>}> $sections */
        $sections = json_decode((string) file_get_contents(database_path('seeders/data/assistant_sections.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach ($sections as $order => $section) {
            $record = Section::firstOrCreate(['title' => $section['title']], $section + ['sort_order' => ($order + 1) * 10, 'is_active' => true]);

            if ($record->videos === null && ($section['videos'] ?? []) !== []) {
                $record->update(['videos' => $section['videos']]);
            }
        }
    }
}
