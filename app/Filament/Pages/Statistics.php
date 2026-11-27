<?php

namespace App\Filament\Pages;

use App\Enums\Catalog;
use App\Enums\Permission;
use App\Enums\ServiceRequestStatus;
use App\Filament\NavigationGroup;
use App\Filament\Support\HasHelpText;
use App\Filament\Widgets\Statistics\ClientsTableWidget;
use App\Filament\Widgets\Statistics\KpisWidget;
use App\Filament\Widgets\Statistics\MonthlyChart;
use App\Filament\Widgets\Statistics\OperatorsChart;
use App\Filament\Widgets\Statistics\PersonTypeChart;
use App\Filament\Widgets\Statistics\ResultsChart;
use App\Filament\Widgets\Statistics\ServiceTypeChart;
use App\Filament\Widgets\Statistics\StatusChart;
use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\User;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Estadísticas (v1: Estadísticas DD y Estadísticas generales, unidas con un filtro por tipo de servicio).
 * Gráficos nativos de Filament; mismo alcance de datos que el resto de la aplicación.
 */
class Statistics extends BaseDashboard
{
    use HasHelpText;

    protected static string $help = 'statistics';

    use HasFiltersForm;

    protected static string $routePath = 'estadisticas';

    protected static ?string $title = 'Estadísticas';

    protected static ?string $navigationLabel = 'Estadísticas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Reports;

    protected static ?int $navigationSort = 10;

    public static function canAccess(): bool
    {
        return self::actor()->checkPermissionTo(Permission::ServiceStatistics->value);
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->columns(['md' => 3, 'xl' => 6])->schema([
                Select::make('type_service')->label('Servicio')->options(fn () => CatalogItem::options(Catalog::ServiceTypes)),
                Select::make('status')->label('Estado')->options(ServiceRequestStatus::class),
                Select::make('result')->label('Resultado')->options(fn () => CatalogItem::options(Catalog::Results)),
                Select::make('company_id')->label('Cliente')->searchable()
                    ->options(fn () => Company::query()->visibleTo(self::actor())->orderBy('name')->pluck('name', 'id')->all())
                    ->visible(fn () => self::actor()->hasAnyPermissionOf(Permission::Root, Permission::ScopeAllRequests, Permission::ScopeAssignedCompanies)),
                DatePicker::make('from')->label('Desde'),
                DatePicker::make('until')->label('Hasta'),
            ]),
        ]);
    }

    public function getWidgets(): array
    {
        return [
            KpisWidget::class,
            MonthlyChart::class,
            ResultsChart::class,
            StatusChart::class,
            OperatorsChart::class,
            PersonTypeChart::class,
            ServiceTypeChart::class,
            ClientsTableWidget::class,
        ];
    }

    private static function actor(): User
    {
        /** @var User */
        return auth()->user();
    }
}
