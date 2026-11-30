<?php

namespace App\Filament\Pages;

use App\Enums\AiResponseStatus;
use App\Enums\Catalog;
use App\Enums\ServiceRequestStatus;
use App\Exports\OperatorAuditReport;
use App\Filament\NavigationGroup;
use App\Filament\Resources\ServiceRequests\Support\RequestActions;
use App\Filament\Support\HasHelpText;
use App\Filament\Support\Semaforo;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\ServiceRequests\OperatorPerformance;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnitEnum;

/**
 * Auditoría de operadores: el trabajo de cada operador sobre las solicitudes que ha tomado (tiempos, rechazos,
 * cancelaciones, devoluciones) y lo que se le entregó al cliente. Solo lectura: no hay acciones que cambien nada.
 */
class OperatorAudit extends Page implements HasTable
{
    use HasHelpText;

    protected static string $help = 'operator_audit';

    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Reports;

    protected static ?string $navigationLabel = 'Auditoría de operadores';

    protected static ?string $title = 'Auditoría de operadores';

    protected static ?string $slug = 'auditoria-operadores';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.operator-audit';

    public static function canAccess(): bool
    {
        return Gate::allows('audit', ServiceRequest::class);
    }

    public function table(Table $table): Table
    {
        $performance = app(OperatorPerformance::class);

        return $table
            ->query(fn () => $performance->query(self::actor()))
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
            ->filters([
                SelectFilter::make('user_operador_id')->label('Operador')->relationship('operator', 'name')
                    ->getOptionLabelFromRecordUsing(fn (User $record) => $record->fullName())
                    ->searchable()->preload(),
                SelectFilter::make('company')->label('Cliente')->relationship('user.company', 'name')->searchable()->preload(),
                SelectFilter::make('type_service')->label('Servicio')->options(fn () => CatalogItem::options(Catalog::ServiceTypes)),
                SelectFilter::make('status')->label('Estado')->options(ServiceRequestStatus::class)->multiple(),
                SelectFilter::make('result')->label('Resultado')->options(fn () => CatalogItem::options(Catalog::Results)),
                TernaryFilter::make('is_pep')->label('¿Es PEP?'),
                SelectFilter::make('origin')->label('Cerrada con')
                    ->options(['ai' => 'La respuesta de la IA', 'operator' => 'El operador'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'ai' => $query->where('status', ServiceRequestStatus::Done)->where('ai_response_status', AiResponseStatus::Approved),
                        'operator' => $query->where('status', ServiceRequestStatus::Done)
                            ->where(fn (Builder $q) => $q->whereNull('ai_response_status')->orWhere('ai_response_status', '!=', AiResponseStatus::Approved)),
                        default => $query,
                    }),
                Filter::make('created_at')->label('Fecha de solicitud')
                    ->schema([
                        DatePicker::make('from')->label('Solicitada desde'),
                        DatePicker::make('until')->label('Solicitada hasta'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, string $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, string $date) => $q->whereDate('created_at', '<=', $date))),
            ])
            ->filtersFormColumns(2)
            ->recordActions([
                ActionGroup::make([
                    RequestActions::info(),
                    RequestActions::tracking(history: true)->label('Ver historial')->icon(Heroicon::OutlinedClock),
                    RequestActions::reports(),
                ]),
            ])
            ->toolbarActions([
                Action::make('export')->label('Descargar Excel')->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(fn () => $this->export()),
            ]);
    }

    /**
     * Indicadores por operador con los mismos filtros y búsqueda de la tabla.
     *
     * @return list<array{operator: string, assigned: int, done: int, open: int, overdue: int, rejected: int, rejected_pct: float, cancelled: int, cancelled_pct: float, intensified: int, resets: int, ai_closed: int, avg_wait_days: ?float, avg_response_days: ?float}>
     */
    public function indicators(): array
    {
        /** @var Builder<ServiceRequest> $query */
        $query = $this->getFilteredTableQuery();

        return app(OperatorPerformance::class)->byOperator($query);
    }

    public function overdueDays(): int
    {
        return (int) config('compliance.audit.overdue_days');
    }

    public function export(): BinaryFileResponse
    {
        /** @var Builder<ServiceRequest> $query */
        $query = $this->getFilteredSortedTableQuery();

        return Excel::download(
            new OperatorAuditReport($query, $this->indicators()),
            'Auditoria_operadores_'.now()->timezone((string) config('compliance.display_timezone'))->format('d-m-Y-His').'.xlsx',
        );
    }

    private static function actor(): User
    {
        /** @var User */
        return auth()->user();
    }
}
