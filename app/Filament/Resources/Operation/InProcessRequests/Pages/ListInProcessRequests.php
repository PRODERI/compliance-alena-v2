<?php

namespace App\Filament\Resources\Operation\InProcessRequests\Pages;

use App\Filament\Resources\Operation\InProcessRequests\InProcessRequestResource;
use App\Filament\Support\HasHelpText;
use Filament\Resources\Pages\ListRecords;

class ListInProcessRequests extends ListRecords
{
    use HasHelpText;

    protected static string $help = 'in_process';

    protected static string $resource = InProcessRequestResource::class;

    protected static ?string $title = 'En proceso';
}
