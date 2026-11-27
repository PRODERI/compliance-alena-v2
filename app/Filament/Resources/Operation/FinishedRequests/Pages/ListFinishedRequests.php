<?php

namespace App\Filament\Resources\Operation\FinishedRequests\Pages;

use App\Filament\Resources\Operation\FinishedRequests\FinishedRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListFinishedRequests extends ListRecords
{
    protected static string $resource = FinishedRequestResource::class;

    protected static ?string $title = 'Finalizadas';
}
