<?php

namespace App\Filament\Resources\Operation\FinishedRequests\Pages;

use App\Filament\Resources\Operation\FinishedRequests\FinishedRequestResource;
use App\Filament\Support\HasHelpText;
use Filament\Resources\Pages\ListRecords;

class ListFinishedRequests extends ListRecords
{
    use HasHelpText;

    protected static string $help = 'finished';

    protected static string $resource = FinishedRequestResource::class;

    protected static ?string $title = 'Finalizadas';
}
