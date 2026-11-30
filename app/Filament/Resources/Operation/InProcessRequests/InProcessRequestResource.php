<?php

namespace App\Filament\Resources\Operation\InProcessRequests;

use App\Enums\ServiceRequestStatus;
use App\Filament\Resources\Operation\InProcessRequests\Pages\ListInProcessRequests;
use App\Filament\Resources\Operation\Support\OperatorActions;
use App\Filament\Resources\Operation\Support\OperatorInbox;
use App\Filament\Resources\ServiceRequests\Support\RequestActions;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Solicitudes del operador en proceso o intensificadas (v1: ListServiceRequestAssignedLivewire). */
class InProcessRequestResource extends OperatorInbox
{
    protected static ?string $slug = 'operacion/en-proceso';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static ?string $navigationLabel = 'En proceso';

    protected static ?int $navigationSort = 20;

    protected static function inbox(Builder $query, User $user): void
    {
        $query->whereIn('status', [ServiceRequestStatus::InProcess, ServiceRequestStatus::Intensified, ServiceRequestStatus::Rejected])
            ->where('user_operador_id', $user->id);
    }

    /** El menú no cuenta las rechazadas: esperan la corrección del cliente. */
    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->where('status', '!=', ServiceRequestStatus::Rejected)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function table(Table $table): Table
    {
        return self::baseTable($table)
            ->recordActions([
                OperatorActions::aiReview(),
                OperatorActions::manage(),
                ActionGroup::make([
                    RequestActions::info(),
                    RequestActions::tracking(),
                    OperatorActions::reject(),
                    OperatorActions::cancel(),
                    OperatorActions::reset(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInProcessRequests::route('/'),
        ];
    }
}
