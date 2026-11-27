<?php

namespace App\Filament\Pages;

use App\Enums\Catalog;
use App\Filament\NavigationGroup;
use App\Filament\Support\HasHelpText;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\ServiceRequests\ServiceRequestTimeline;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/**
 * Historial de solicitudes (función de v1, PR #13/#14): buscar por número de documento del evaluado y ver
 * la línea de tiempo de cada solicitud. Lo ve quien tiene el permiso service.history.
 */
class RequestHistory extends Page implements HasTable
{
    use HasHelpText;

    protected static string $help = 'history';

    use InteractsWithTable;

    /** Máximo de resultados de la búsqueda (v1: 50). */
    private const MAX_RESULTS = 50;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Reports;

    protected static ?string $navigationLabel = 'Historial de solicitudes';

    protected static ?string $title = 'Historial de solicitudes';

    protected static ?string $slug = 'historial-solicitudes';

    protected string $view = 'filament.pages.request-history';

    public static function canAccess(): bool
    {
        return Gate::allows('viewHistory', ServiceRequest::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => ServiceRequest::query()
                ->with('user.company')
                ->when(mb_strlen(trim((string) $this->getTableSearch())) < 3, fn (Builder $query) => $query->whereRaw('1 = 0'))
                ->latest()
                ->limit(self::MAX_RESULTS))
            ->searchPlaceholder('Número de documento (mínimo 3 dígitos)')
            ->emptyStateHeading('Busque por número de documento')
            ->emptyStateDescription('Escriba al menos 3 dígitos del documento del evaluado.')
            ->paginated(false)
            ->columns([
                TextColumn::make('code')->label('Código')->fontFamily('mono'),
                TextColumn::make('name_of_the_evaluated')->label('Evaluado')->wrap(),
                TextColumn::make('identification_number')->label('Documento')
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('identification_number', 'like', trim($search).'%')),
                TextColumn::make('user.company.name')->label('Cliente')->wrap(),
                TextColumn::make('type_service')->label('Servicio')
                    ->formatStateUsing(fn (string $state) => CatalogItem::labelFor(Catalog::ServiceTypes, $state)),
                TextColumn::make('status')->label('Estado')->badge(),
                TextColumn::make('created_at')->label('Creada')->dateTime('d/m/Y h:i A'),
            ])
            ->recordActions([
                Action::make('timeline')->label('Ver historial')->icon(Heroicon::OutlinedClock)->button()
                    ->modalHeading(fn (ServiceRequest $record) => "Historial de {$record->code} · {$record->name_of_the_evaluated}")
                    ->modalSubmitAction(false)->modalCancelActionLabel('Cerrar')->modalWidth('2xl')
                    ->modalContent(fn (ServiceRequest $record) => view('filament.pages.request-timeline', [
                        'events' => app(ServiceRequestTimeline::class)->for($record, self::actor()),
                    ])),
            ]);
    }

    private static function actor(): User
    {
        /** @var User */
        return auth()->user();
    }
}
