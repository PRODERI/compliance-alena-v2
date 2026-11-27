<?php

namespace App\Filament\Resources\Operation\InProcessRequests\Pages;

use App\Filament\Resources\Operation\InProcessRequests\InProcessRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListInProcessRequests extends ListRecords
{
    protected static string $resource = InProcessRequestResource::class;

    protected static ?string $title = 'En proceso';
}
