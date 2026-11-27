<?php

namespace App\Filament\Pages\Support;

use App\Enums\Permission;
use App\Exports\Support\TicketReportExport;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Support\SupportUi;
use App\Services\Support\TicketReportService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnitEnum;

/**
 * Reportes de soporte (v1: Support/Admin/Reports): volumen, tiempos, cumplimiento de SLA y calificación por agente,
 * categoría y empresa, más la tabla de control de atención. Todo sale de TicketReportService.
 *
 * @property-read Schema $form
 */
class SupportReports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Support;

    protected static ?string $navigationLabel = 'Reportes de soporte';

    protected static ?string $title = 'Reportes de soporte';

    protected static ?string $slug = 'soporte/reportes';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.support.reports';

    /** Filas de la tabla de control que se muestran en pantalla (el Excel lleva todas). */
    private const CONTROL_ROWS = 50;

    /** @var array<string, mixed>|null */
    public ?array $filters = [];

    public static function canAccess(): bool
    {
        return SupportUi::actor()->checkPermissionTo(Permission::SupportReports->value);
    }

    public function mount(): void
    {
        $this->form->fill([
            'from' => now()->startOfMonth()->toDateString(),
            'to' => now()->toDateString(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $options = app(TicketReportService::class)->filterOptions(SupportUi::actor());

        return $schema->statePath('filters')->columns(5)->components([
            DatePicker::make('from')->label('Desde')->live()->required(),
            DatePicker::make('to')->label('Hasta')->live()->required()->afterOrEqual('from'),
            Select::make('agent_id')->label('Agente')->placeholder('Todos')->searchable()->live()->options($options['agents']),
            Select::make('category_id')->label('Categoría')->placeholder('Todas')->live()->options($options['categories']),
            Select::make('company_id')->label('Empresa')->placeholder('Todas')->searchable()->live()->options($options['companies']),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Descargar Excel')->icon(Heroicon::OutlinedArrowDownTray)
                ->action(fn () => $this->export()),
        ];
    }

    public function export(): BinaryFileResponse
    {
        abort_unless(self::canAccess(), 403);

        return Excel::download(
            new TicketReportExport(SupportUi::actor(), $this->currentFilters()),
            'Reporte_soporte_'.now()->timezone((string) config('compliance.display_timezone'))->format('d-m-Y-His').'.xlsx',
        );
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $service = app(TicketReportService::class);
        $actor = SupportUi::actor();
        $filters = $this->currentFilters();

        return [
            'indicators' => $service->indicators($actor, $filters),
            'byAgent' => $service->byAgent($actor, $filters),
            'byCategory' => $service->byCategory($actor, $filters),
            'byCompany' => $service->byCompany($actor, $filters),
            'control' => $service->controlTable($actor, $filters, self::CONTROL_ROWS),
            'controlLimit' => self::CONTROL_ROWS,
            'minutes' => fn (int|float|null $value) => TicketReportService::formatMinutes($value),
        ];
    }

    /** @return array<string, mixed> */
    private function currentFilters(): array
    {
        return array_filter((array) $this->filters, fn ($value) => filled($value));
    }
}
