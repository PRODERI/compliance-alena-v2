<?php

namespace App\Filament\Resources\CounterpartyTypes\Pages;

use App\Filament\Resources\CounterpartyTypes\CounterpartyTypeResource;
use App\Filament\Support\CreatesFromTable;
use App\Filament\Support\HasHelpText;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCounterpartyTypes extends ListRecords
{
    use CreatesFromTable;
    use HasHelpText;

    protected static string $help = 'counterparty_types';

    protected static string $resource = CounterpartyTypeResource::class;

    protected function tableCreateActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
