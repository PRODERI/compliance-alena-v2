<?php

namespace App\Filament\Resources\Companies\Pages;

use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Support\CreatesFromTable;
use App\Filament\Support\HasHelpText;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCompanies extends ListRecords
{
    use CreatesFromTable;
    use HasHelpText;

    protected static string $help = 'companies';

    protected static string $resource = CompanyResource::class;

    protected function tableCreateActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
