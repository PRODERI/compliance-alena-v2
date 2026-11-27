<?php

namespace App\Filament\Resources\Operation\UnattendedRequests\Pages;

use App\Filament\Resources\Operation\UnattendedRequests\UnattendedRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListUnattendedRequests extends ListRecords
{
    protected static string $resource = UnattendedRequestResource::class;

    protected static ?string $title = 'Sin asignar';
}
