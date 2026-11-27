<?php

namespace App\Filament\Resources\Support\CannedResponses\Pages;

use App\Filament\Resources\Support\CannedResponses\CannedResponseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCannedResponses extends ManageRecords
{
    protected static string $resource = CannedResponseResource::class;

    protected static ?string $title = 'Respuestas predefinidas';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nueva respuesta')
                ->mutateDataUsing(fn (array $data) => CannedResponseResource::withAuthor($data)),
        ];
    }
}
