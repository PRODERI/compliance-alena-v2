<?php

namespace App\Filament\Resources\Support\CannedResponses\Pages;

use App\Filament\Resources\Support\CannedResponses\CannedResponseResource;
use App\Filament\Support\CreatesFromTable;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCannedResponses extends ManageRecords
{
    use CreatesFromTable;

    protected static string $resource = CannedResponseResource::class;

    protected static ?string $title = 'Respuestas predefinidas';

    protected function tableCreateActions(): array
    {
        return [
            CreateAction::make()->label('Nueva respuesta')
                ->mutateDataUsing(fn (array $data) => CannedResponseResource::withAuthor($data)),
        ];
    }
}
