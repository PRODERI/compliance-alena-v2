<?php

namespace App\Filament\Resources\Operation\UnattendedRequests\Pages;

use App\Filament\Resources\Operation\UnattendedRequests\UnattendedRequestResource;
use App\Filament\Support\HasHelpText;
use Filament\Resources\Pages\ListRecords;

class ListUnattendedRequests extends ListRecords
{
    use HasHelpText;

    protected static string $help = 'unattended';

    protected static string $resource = UnattendedRequestResource::class;

    protected static ?string $title = 'Sin asignar';
}
