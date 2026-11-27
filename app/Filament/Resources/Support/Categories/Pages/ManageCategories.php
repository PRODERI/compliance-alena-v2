<?php

namespace App\Filament\Resources\Support\Categories\Pages;

use App\Filament\Resources\Support\Categories\CategoryResource;
use App\Filament\Support\CreatesFromTable;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCategories extends ManageRecords
{
    use CreatesFromTable;

    protected static string $resource = CategoryResource::class;

    protected static ?string $title = 'Categorías de soporte';

    protected function tableCreateActions(): array
    {
        return [
            CreateAction::make()->label('Nueva categoría'),
        ];
    }
}
