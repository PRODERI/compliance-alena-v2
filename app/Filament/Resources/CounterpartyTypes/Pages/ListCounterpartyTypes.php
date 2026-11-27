<?php

namespace App\Filament\Resources\CounterpartyTypes\Pages;

use App\Filament\Resources\CounterpartyTypes\CounterpartyTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCounterpartyTypes extends ListRecords
{
    protected static string $resource = CounterpartyTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
