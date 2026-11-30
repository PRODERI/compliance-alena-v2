<?php

namespace App\Filament\Pages;

use App\Enums\Catalog;
use App\Enums\ServiceRequestStatus;
use App\Exports\OperatorAuditReport;
use App\Filament\NavigationGroup;
use App\Filament\Resources\ServiceRequests\Support\RequestActions;
use App\Filament\Support\HasHelpText;
use App\Filament\Support\Semaforo;
use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\CounterpartyType;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\ServiceRequests\OperatorPerformance;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnitEnum;

/**
 * Auditoría de operadores: el trabajo de cada operador sobre las solicitudes que ha tomado (tiempos, rechazos,
 * cancelaciones, devoluciones) y lo que se le entregó al cliente. Dos pestañas, Rendimiento y Solicitudes, con los
 * mismos filtros arriba. Solo lectura: no hay acciones que cambien nada.
 */
class OperatorAudit extends Page implements HasTable
{
    use HasFiltersForm, InteractsWithTable {
        InteractsWithTable::normalizeTableFilterValuesFromQueryString insteadof HasFiltersForm;
    }
    use HasHelpText;

    protected static string $help = 'operator_audit';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Reports;

    protected static ?string $navigationLabel = 'Auditoría de operadores';

    protected static ?string $title = 'Auditoría de operadores';

    protected static ?string $slug = 'auditoria-operadores';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.operator-audit';

    /** Pestaña visible: performance (Rendimiento) o requests (Solicitudes). */
    #[Url]
    public string $tab = 'performance';

    public static function canAccess(): bool
    {
        return Gate::allows('audit', ServiceRequest::class);
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->columns(['md' => 2, 'xl' => 4])->schema([
                Select::make('period')->label('Periodo')
                    ->options(['this_month' => 'Este mes', 'last_month' => 'Mes anterior', 'last_30' => 'Últimos 30 días', 'last_90' => 'Últimos 90 días', 'this_year' => 'Este año'])
                    ->afterStateUpdated(function (?string $state, Set $set) {
                        [$from, $until] = OperatorPerformance::period($state) ?? [null, null];
                        $set('from', $from);
                        $set('until', $until);
                    }),
                Select::make('date_field')->label('Las fechas son de')->selectablePlaceholder(false)->default('created')
                    ->options(['created' => 'La solicitud', 'closed' => 'El cierre']),
                DatePicker::make('from')->label('Desde'),
                DatePicker::make('until')->label('Hasta'),
                Select::make('user_operador_id')->label('Operador')->searchable()
                    ->options(fn () => User::query()->whereIn('id', ServiceRequest::query()->visibleTo(self::actor())->whereNotNull('user_operador_id')->select('user_operador_id'))
                        ->orderBy('name')->get()->mapWithKeys(fn (User $user) => [$user->id => $user->fullName()])->all()),
                Select::make('company_id')->label('Cliente')->searchable()
                    ->options(fn () => Company::query()->visibleTo(self::actor())->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('type_service')->label('Servicio')->options(fn () => CatalogItem::options(Catalog::ServiceTypes)),
                Select::make('status')->label('Estado')->options(ServiceRequestStatus::class)->multiple(),
                Select::make('result')->label('Resultado')->options(fn () => CatalogItem::options(Catalog::Results)),
                Select::make('person_type')->label('Tipo de persona')->options(fn () => CatalogItem::options(Catalog::PersonTypes)),
                Select::make('counterparty')->label('Contraparte')->searchable()
                    ->options(fn () => CounterpartyType::query()->orderBy('label')->pluck('label', 'name')->all()),
                Select::make('is_pep')->label('¿Es PEP?')->options(['1' => 'Sí', '0' => 'No']),
                Select::make('origin')->label('Cerrada con')->options(['ai' => 'La respuesta de la IA', 'operator' => 'El operador']),
                Select::make('situation')->label('Situación')
                    ->options(['overdue' => 'Atrasadas', 'rejected' => 'Con rechazo al cliente', 'reset' => 'Devueltas al inicio']),
            ]),
        ]);
    }

    public function table(Table $table): Table
    {
        $performance = app(OperatorPerformance::class);

        return $table
            ->query(fn () => $this->filteredQuery())
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')->label('Código')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('operator.name')->label('Operador')->placeholder('Sin operador')
                    ->formatStateUsing(fn (ServiceRequest $record) => $record->operator?->fullName()),
                TextColumn::make('user.company.name')->label('Cliente')->searchable()->wrap()
                    ->description(fn (ServiceRequest $record) => $record->user?->fullName()),
                TextColumn::make('type_service')->label('Servicio')->badge()->toggleable()
                    ->formatStateUsing(fn (string $state) => CatalogItem::labelFor(Catalog::ServiceTypes, $state))
                    ->color(fn (string $state) => CatalogItem::colorFor(Catalog::ServiceTypes, $state)),
                TextColumn::make('name_of_the_evaluated')->label('Evaluado')->searchable()->wrap(),
                TextColumn::make('identification_number')->label('Identificación')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->label('Estado')->badge(),
                TextColumn::make('result')->label('Resultado')->badge()->placeholder('—')
                    ->formatStateUsing(fn (?string $state) => CatalogItem::labelFor(Catalog::Results, $state))
                    ->color(fn (?string $state) => CatalogItem::colorFor(Catalog::Results, $state))
                    ->icon(fn (?string $state) => Semaforo::icon(CatalogItem::colorFor(Catalog::Results, $state))),
                IconColumn::make('is_pep')->label('PEP')->boolean()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('ai_response_status')->label('Respuesta IA')->badge()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Solicitada')->dateTime('d/m/Y h:i A')->sortable(),
                TextColumn::make('taken_at')->label('Tomada')->dateTime('d/m/Y h:i A')->placeholder('—')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('taken_at', $direction)),
                TextColumn::make('date_end_service')->label('Cerrada')->dateTime('d/m/Y h:i A')->placeholder('—')->sortable()
                    ->state(fn (ServiceRequest $record) => $record->conceptIssuedAt()),
                TextColumn::make('wait')->label('Espera')->placeholder('—')
                    ->tooltip('De la solicitud a la toma')
                    ->state(fn (ServiceRequest $record) => OperatorPerformance::formatDays($performance->waitDays($record))),
                TextColumn::make('response')->label('Respuesta')->placeholder('—')
                    ->tooltip('De la toma al cierre con resultado')
                    ->state(fn (ServiceRequest $record) => OperatorPerformance::formatDays($performance->responseDays($record))),
                TextColumn::make('rejections_count')->label('Rechazos')->numeric()->alignEnd()->toggleable()
                    ->color(fn (int $state) => $state > 0 ? 'danger' : null),
                TextColumn::make('resets_count')->label('Devoluciones')->numeric()->alignEnd()->toggleable()
                    ->tooltip('Veces que se devolvió al inicio')
                    ->color(fn (int $state) => $state > 0 ? 'warning' : null),
            ])
            ->recordActions([
                ActionGroup::make([
                    RequestActions::info(),
                    RequestActions::tracking(history: true)->label('Ver historial')->icon(Heroicon::OutlinedClock),
                    RequestActions::reports(),
                ]),
            ]);
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Descargar Excel')->icon(Heroicon::OutlinedArrowDownTray)
                ->action(fn () => $this->export()),
        ];
    }

    /** Al cambiar un filtro, la tabla vuelve a la primera página. */
    public function updated(string $property): void
    {
        if (str_starts_with($property, 'filters')) {
            $this->resetPage($this->getTablePaginationPageName());
        }
    }

    /**
     * Indicadores por operador con los filtros de arriba.
     *
     * @return list<array{operator: string, assigned: int, done: int, open: int, overdue: int, rejected: int, rejected_pct: float, cancelled: int, cancelled_pct: float, intensified: int, resets: int, ai_closed: int, avg_wait_days: ?float, avg_response_days: ?float}>
     */
    public function indicators(): array
    {
        return app(OperatorPerformance::class)->byOperator($this->filteredQuery());
    }

    public function overdueDays(): int
    {
        return (int) config('compliance.audit.overdue_days');
    }

    public function export(): BinaryFileResponse
    {
        return Excel::download(
            new OperatorAuditReport($this->filteredQuery()->latest(), $this->indicators()),
            'Auditoria_operadores_'.now()->timezone((string) config('compliance.display_timezone'))->format('d-m-Y-His').'.xlsx',
        );
    }

    /** @return Builder<ServiceRequest> */
    private function filteredQuery(): Builder
    {
        $performance = app(OperatorPerformance::class);

        return $performance->applyFilters($performance->query(self::actor()), $this->filters ?? []);
    }

    private static function actor(): User
    {
        /** @var User */
        return auth()->user();
    }
}
