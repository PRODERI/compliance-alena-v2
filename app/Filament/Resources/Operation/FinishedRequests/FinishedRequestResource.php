<?php

namespace App\Filament\Resources\Operation\FinishedRequests;

use App\Enums\ServiceRequestStatus;
use App\Filament\Resources\Operation\FinishedRequests\Pages\ListFinishedRequests;
use App\Filament\Resources\Operation\Support\OperatorActions;
use App\Filament\Resources\Operation\Support\OperatorInbox;
use App\Filament\Resources\ServiceRequests\Support\RequestActions;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Solicitudes cerradas por el operador (v1: ListServiceRequestFinishedLivewire). */
class FinishedRequestResource extends OperatorInbox
{
    protected static ?string $slug = 'operacion/finalizadas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static ?string $navigationLabel = 'Finalizadas';

    protected static ?int $navigationSort = 30;

    protected static function inbox(Builder $query, User $user): void
    {
        $query->whereIn('status', [ServiceRequestStatus::Done, ServiceRequestStatus::Cancelled, ServiceRequestStatus::CancelledByClient])->where('user_operador_id', $user->id);
    }

    public static function getNavigationBadge(): ?string
    {
        return null;
    }

    public static function table(Table $table): Table
    {
        return self::baseTable($table)->defaultSort('date_end_service', 'desc')
            ->recordActions([
                ActionGroup::make([
                    RequestActions::info(),
                    RequestActions::tracking(),
                    RequestActions::reports(),
                    OperatorActions::updateReports(),
                    OperatorActions::reset(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFinishedRequests::route('/'),
        ];
    }
}
