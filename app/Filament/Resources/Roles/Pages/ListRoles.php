<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Support\CreatesFromTable;
use App\Filament\Support\HasHelpText;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRoles extends ListRecords
{
    use CreatesFromTable;
    use HasHelpText;

    protected static string $help = 'roles';

    protected static string $resource = RoleResource::class;

    protected function tableCreateActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
