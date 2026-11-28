<?php

namespace App\Filament\Resources\Operation\Support;

use App\Enums\Catalog;
use App\Enums\Permission;
use App\Enums\RequestValidity;
use App\Filament\NavigationGroup;
use App\Filament\Support\Semaforo;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Base de las bandejas del operador (v1: Sin asignar, En proceso, Finalizadas). Solo lectura de lista:
 * los cambios se hacen con las acciones de OperatorActions.
 */
abstract class OperatorInbox extends Resource
{
    protected static ?string $model = ServiceRequest::class;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Operation;

    protected static ?string $modelLabel = 'solicitud';

    protected static ?string $pluralModelLabel = 'solicitudes';

    /** @param  Builder<Model>  $query */
    abstract protected static function inbox(Builder $query, User $user): void;

    public static function canViewAny(): bool
    {
        return self::actor()->checkPermissionTo(Permission::OperatorService->value);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = ServiceRequest::constrainToVisible(parent::getEloquentQuery()->with(['user.company', 'operator']), self::actor());
        static::inbox($query, self::actor());

        return $query;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->count();

        return $count > 0 ? (string) $count : null;
    }

    /** $withOutcome: muestra la respuesta de la IA y el resultado (no aplica a lo que nadie ha tomado). */
    protected static function baseTable(Table $table, bool $withOutcome = true): Table
    {
        return $table
            ->defaultSort('created_at')
            ->columns([
                TextColumn::make('code')->label('Código')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('user.company.name')->label('Cliente')->searchable()->wrap()
                    ->description(fn (ServiceRequest $record) => $record->user?->fullName()),
                TextColumn::make('type_service')->label('Servicio')->badge()
                    ->formatStateUsing(fn (string $state) => CatalogItem::labelFor(Catalog::ServiceTypes, $state))
                    ->color(fn (string $state) => CatalogItem::colorFor(Catalog::ServiceTypes, $state)),
                TextColumn::make('name_of_the_evaluated')->label('Evaluado')->searchable()->wrap(),
                TextColumn::make('identification_number')->label('Identificación')->searchable(),
                TextColumn::make('counterparty')->label('Contraparte')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->label('Estado')->badge(),
                ...$withOutcome ? [
                    TextColumn::make('ai_response_status')->label('Respuesta IA')->badge()->placeholder('—')->toggleable(),
                    TextColumn::make('result')->label('Resultado')->badge()->placeholder('—')->toggleable()
                        ->formatStateUsing(fn (?string $state) => CatalogItem::labelFor(Catalog::Results, $state))
                        ->color(fn (?string $state) => CatalogItem::colorFor(Catalog::Results, $state))
                        ->icon(fn (?string $state) => Semaforo::icon(CatalogItem::colorFor(Catalog::Results, $state))),
                ] : [],
                TextColumn::make('created_at')->label('Solicitada')->dateTime('d/m/Y h:i A')->sortable(),
                TextColumn::make('validity')->label('Vigencia')->badge()->toggleable(isToggledHiddenByDefault: true)
                    ->state(fn (ServiceRequest $record) => ($issuedAt = $record->conceptIssuedAt()) ? RequestValidity::for($issuedAt) : null),
            ])
            ->filters([
                SelectFilter::make('company')->label('Cliente')->relationship('user.company', 'name')->searchable()->preload(),
                SelectFilter::make('type_service')->label('Servicio')->options(fn () => CatalogItem::options(Catalog::ServiceTypes)),
                Filter::make('created_at')->label('Fecha de solicitud')
                    ->schema([
                        DatePicker::make('from')->label('Solicitada desde'),
                        DatePicker::make('until')->label('Solicitada hasta'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, string $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, string $date) => $q->whereDate('created_at', '<=', $date))),
            ]);
    }

    protected static function actor(): User
    {
        /** @var User */
        return auth()->user();
    }
}
