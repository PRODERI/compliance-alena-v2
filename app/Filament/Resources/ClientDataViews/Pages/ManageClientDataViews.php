<?php

namespace App\Filament\Resources\ClientDataViews\Pages;

use App\Filament\Resources\ClientDataViews\ClientDataViewResource;
use App\Models\ClientDataView;
use App\Services\ClientViews\ClientViewSync;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageClientDataViews extends ManageRecords
{
    protected static string $resource = ClientDataViewResource::class;

    protected static ?string $title = 'Vistas por cliente';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')->label('Sincronizar todas')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Vuelve a crear todas las vistas activas y quita las inactivas.')
                ->action(function () {
                    $result = app(ClientViewSync::class)->sync();
                    Notification::make()->success()
                        ->title(count($result['created']).' vista(s) activa(s) sincronizada(s)')->send();
                }),
            CreateAction::make()->label('Nueva vista')->modalHeading('Nueva vista por cliente')
                ->after(fn (ClientDataView $record) => ClientDataViewResource::apply($record)),
        ];
    }
}
