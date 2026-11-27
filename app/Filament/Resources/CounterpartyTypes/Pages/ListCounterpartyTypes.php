<?php

namespace App\Filament\Resources\CounterpartyTypes\Pages;

use App\Filament\Resources\CounterpartyTypes\CounterpartyTypeResource;
use App\Filament\Support\HasHelpText;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCounterpartyTypes extends ListRecords
{
    use HasHelpText;

    protected static string $help = 'counterparty_types';

    protected static string $resource = CounterpartyTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
