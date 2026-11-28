<?php

namespace App\Filament\Resources\Operation\UnattendedRequests;

use App\Enums\ServiceRequestStatus;
use App\Filament\Resources\Operation\Support\OperatorActions;
use App\Filament\Resources\Operation\Support\OperatorInbox;
use App\Filament\Resources\Operation\UnattendedRequests\Pages\ListUnattendedRequests;
use App\Filament\Resources\ServiceRequests\Support\RequestActions;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Pendientes, rechazadas y canceladas que nadie ha tomado (v1: ListServiceRequestUnattendedLivewire, sin las canceladas). */
class UnattendedRequestResource extends OperatorInbox
{
    protected static ?string $slug = 'operacion/sin-asignar';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static ?string $navigationLabel = 'Sin asignar';

    protected static ?int $navigationSort = 10;

    protected static function inbox(Builder $query, User $user): void
    {
        $query->whereIn('status', [ServiceRequestStatus::Pending, ServiceRequestStatus::Rejected, ServiceRequestStatus::Cancelled, ServiceRequestStatus::CancelledByClient])
            ->whereNull('user_operador_id');
    }

    /** El menú cuenta solo las pendientes: las rechazadas sin operador no esperan que nadie las tome. */
    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->where('status', ServiceRequestStatus::Pending)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function table(Table $table): Table
    {
        return self::baseTable($table, withOutcome: false)
            ->recordActions([
                OperatorActions::take(),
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
            'index' => ListUnattendedRequests::route('/'),
        ];
    }
}
