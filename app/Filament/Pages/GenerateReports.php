<?php

namespace App\Filament\Pages;

use App\Enums\Catalog;
use App\Enums\Permission;
use App\Enums\ServiceRequestStatus;
use App\Exports\ServiceRequestsReport;
use App\Filament\NavigationGroup;
use App\Filament\Support\HasHelpText;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnitEnum;

/**
 * Generar informes (v1: Reports\GenerarReports): filtrar las solicitudes que el usuario puede ver y
 * descargarlas en Excel con las columnas DD de v1.
 */
class GenerateReports extends Page implements HasTable
{
    use HasHelpText;

    protected static string $help = 'reports';

    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownTray;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Reports;

    protected static ?string $navigationLabel = 'Generar informes';

    protected static ?string $title = 'Generar informes';

    protected static ?string $slug = 'generar-informes';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.pages.generate-reports';

    public static function canAccess(): bool
    {
        return self::actor()->checkPermissionTo(Permission::ServiceReport->value);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => ServiceRequest::query()->visibleTo(self::actor())->with(['user.company', 'operator']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')->label('Código')->searchable(),
                TextColumn::make('created_at')->label('Solicitada')->dateTime('d/m/Y')->sortable(),
                TextColumn::make('user.company.name')->label('Empresa')->wrap(),
                TextColumn::make('name_of_the_evaluated')->label('Evaluado')->searchable()->wrap(),
                TextColumn::make('identification_number')->label('Identificación')->searchable(),
                TextColumn::make('type_service')->label('Servicio')
                    ->formatStateUsing(fn (string $state) => CatalogItem::labelFor(Catalog::ServiceTypes, $state)),
                TextColumn::make('status')->label('Estado')->badge(),
                TextColumn::make('result')->label('Resultado')->placeholder('—')
                    ->formatStateUsing(fn (?string $state) => CatalogItem::labelFor(Catalog::Results, $state)),
                TextColumn::make('operator.name')->label('Operador')->placeholder('—')
                    ->formatStateUsing(fn (ServiceRequest $record) => $record->operator?->fullName())
                    ->visible(fn () => self::withOperator()),
            ])
            ->filters([
                Filter::make('created_at')->label('Fecha de solicitud')
                    ->schema([
                        DatePicker::make('from')->label('Desde'),
                        DatePicker::make('until')->label('Hasta'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, string $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, string $date) => $q->whereDate('created_at', '<=', $date))),
                SelectFilter::make('type_service')->label('Servicio')->options(fn () => CatalogItem::options(Catalog::ServiceTypes)),
                SelectFilter::make('status')->label('Estado')->options(ServiceRequestStatus::class)->multiple(),
                SelectFilter::make('result')->label('Resultado')->options(fn () => CatalogItem::options(Catalog::Results)),
                TernaryFilter::make('is_pep')->label('¿Es PEP?'),
                SelectFilter::make('company')->label('Empresa')->relationship('user.company', 'name')->searchable()->preload()
                    ->visible(fn () => self::actor()->hasAnyPermissionOf(Permission::Root, Permission::ScopeAllRequests, Permission::ScopeAssignedCompanies, Permission::ScopeCompanyRequests)),
                SelectFilter::make('user_operador_id')->label('Operador')->relationship('operator', 'name')
                    ->getOptionLabelFromRecordUsing(fn (User $record) => $record->fullName())
                    ->searchable()->preload()
                    ->visible(fn () => self::withOperator()),
            ], layout: FiltersLayout::AboveContentCollapsible)
            ->toolbarActions([
                Action::make('export')->label('Descargar Excel')->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(fn () => $this->export()),
            ]);
    }

    public function export(): BinaryFileResponse
    {
        /** @var Builder<ServiceRequest> $query */
        $query = $this->getFilteredSortedTableQuery();

        return Excel::download(
            new ServiceRequestsReport($query, self::withOperator()),
            'Informe_'.now()->timezone((string) config('compliance.display_timezone'))->format('d-m-Y-His').'.xlsx',
        );
    }

    private static function withOperator(): bool
    {
        return self::actor()->checkPermissionTo(Permission::OperatorService->value);
    }

    private static function actor(): User
    {
        /** @var User */
        return auth()->user();
    }
}
