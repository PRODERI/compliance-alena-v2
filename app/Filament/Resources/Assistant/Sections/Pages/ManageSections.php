<?php

namespace App\Filament\Resources\Assistant\Sections\Pages;

use App\Filament\Resources\Assistant\Sections\SectionResource;
use App\Filament\Support\CreatesFromTable;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Contracts\Support\Htmlable;

class ManageSections extends ManageRecords
{
    use CreatesFromTable;

    protected static string $resource = SectionResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        return __('assistant.sections.help');
    }

    protected function tableCreateActions(): array
    {
        return [CreateAction::make()];
    }
}
