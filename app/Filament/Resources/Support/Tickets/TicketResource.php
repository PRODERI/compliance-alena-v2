<?php

namespace App\Filament\Resources\Support\Tickets;

use App\Enums\Permission;
use App\Enums\Support\TicketPriority;
use App\Enums\Support\TicketStatus;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Support\SupportUi;
use App\Filament\Resources\Support\Tickets\Pages\ListTickets;
use App\Filament\Resources\Support\Tickets\Pages\ViewTicket;
use App\Models\Support\Category;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Policies\Support\TicketPolicy;
use App\Services\Support\TeamInboxCounts;
use App\Services\Support\TicketAssignmentService;
use App\Services\Support\TicketSlaService;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/**
 * Bandeja del equipo de soporte (v1: Support/Admin/TicketInbox y TicketDetail). Nadie atiende los tickets
 * que él mismo creó; un agente ve los sin asignar y los suyos, un supervisor ve todos.
 */
class TicketResource extends Resource
{
    protected static ?string $model = Ticket::class;

    protected static ?string $slug = 'soporte/bandeja';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Support;

    protected static ?string $navigationLabel = 'Bandeja de soporte';

    protected static ?string $modelLabel = 'ticket';

    protected static ?string $pluralModelLabel = 'tickets de soporte';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'code';

    protected static ?int $navigationSort = 2;

    /** Accesos rápidos del panel y de la bandeja (v1: TicketInbox::QUICK). */
    public const QUICK = [
        'sla_overdue' => 'SLA vencido',
        'sla_soon' => 'SLA por vencer',
        'waiting' => 'En espera del cliente',
        'closing' => 'Por cerrarse',
        'resolved' => 'Resueltos',
    ];

    public static function canViewAny(): bool
    {
        return TicketPolicy::isAgent(SupportUi::actor());
    }

    public static function canView(Model $record): bool
    {
        return $record instanceof Ticket && Gate::allows('viewInternal', $record);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = app(TeamInboxCounts::class)->for(SupportUi::actor())['unassigned'];

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Tickets sin asignar';
    }

    public static function getEloquentQuery(): Builder
    {
        return self::visibleTo(parent::getEloquentQuery())->with(['category', 'agent', 'requester.company', 'related']);
    }

    /** @return Builder<Ticket> */
    public static function ticketQuery(): Builder
    {
        return self::visibleTo(Ticket::query());
    }

    /**
     * Tickets que el usuario puede atender.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private static function visibleTo(Builder $query): Builder
    {
        $user = SupportUi::actor();

        return $query
            ->where('requester_id', '!=', $user->getKey())
            ->when(! TicketPolicy::isManager($user), fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('assigned_to', $user->getKey())
                ->orWhere(fn (Builder $q) => $q->whereNull('assigned_to')->where('status', '!=', TicketStatus::Closed))));
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->columns(4)->schema([
                TextEntry::make('subject')->label('Asunto')->columnSpan(2),
                TextEntry::make('requester')->label('Solicitante')
                    ->state(fn (Ticket $record) => $record->requester?->fullName()),
                TextEntry::make('requester.company.name')->label('Cliente')->placeholder('—'),
                TextEntry::make('category.name')->label('Categoría'),
                TextEntry::make('status')->label('Estado')->badge(),
                TextEntry::make('priority')->label('Prioridad')->badge()->placeholder('Sin definir'),
                TextEntry::make('agent')->label('Agente')->placeholder('Sin asignar')
                    ->state(fn (Ticket $record) => $record->agent?->fullName()),
                TextEntry::make('sla')->label('SLA')->badge()
                    ->state(fn (Ticket $record) => self::slaState($record)['label'])
                    ->color(fn (Ticket $record) => self::slaState($record)['color'])
                    ->tooltip(fn (Ticket $record) => self::slaState($record)['tooltip']),
                TextEntry::make('created_at')->label('Creado')->dateTime('d/m/Y h:i A'),
                TextEntry::make('related.code')->label('Relacionado con')->placeholder('—'),
                TextEntry::make('rating')->label('Calificación')->placeholder('—')
                    ->formatStateUsing(fn (?int $state) => $state ? "{$state} / 5" : null),
            ]),
            SupportUi::conversation(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('code')->label('Código')->searchable()->sortable(),
                TextColumn::make('subject')->label('Asunto')->limit(50)->wrap()
                    ->description(fn (Ticket $record) => $record->requester?->fullName())
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $q) => $q
                        ->where('subject', 'like', "%{$search}%")
                        ->orWhereHas('requester', fn (Builder $q) => $q->where('name', 'like', "%{$search}%")->orWhere('lastname', 'like', "%{$search}%")))),
                TextColumn::make('category.name')->label('Categoría'),
                TextColumn::make('status')->label('Estado')->badge()->sortable(),
                TextColumn::make('priority')->label('Prioridad')->badge()->placeholder('Sin definir')->sortable(),
                TextColumn::make('agent')->label('Agente')->placeholder('Sin asignar')
                    ->state(fn (Ticket $record) => $record->agent?->fullName()),
                TextColumn::make('sla')->label('SLA')->badge()
                    ->state(fn (Ticket $record) => self::slaState($record)['label'])
                    ->color(fn (Ticket $record) => self::slaState($record)['color'])
                    ->tooltip(fn (Ticket $record) => self::slaState($record)['tooltip']),
                TextColumn::make('created_at')->label('Antigüedad')->since()->sortable()
                    ->tooltip(fn (Ticket $record) => $record->created_at?->timezone(config('compliance.display_timezone'))->format('d/m/Y h:i A')),
            ])
            ->filters([
                SelectFilter::make('quick')->label('Acceso rápido')->options(self::QUICK)
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? self::applyQuick($query, (string) $data['value']) : $query),
                SelectFilter::make('status')->label('Estado')->options(TicketStatus::class)->multiple(),
                SelectFilter::make('priority')->label('Prioridad')->options(TicketPriority::class)->multiple(),
                SelectFilter::make('category_id')->label('Categoría')
                    ->options(fn () => Category::query()->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->recordActions([
                Action::make('selfAssign')->label('Tomar')->icon(Heroicon::OutlinedHandRaised)
                    ->visible(fn (Ticket $record) => Gate::allows('selfAssign', $record))
                    ->action(fn (Ticket $record) => SupportUi::run(
                        fn () => app(TicketAssignmentService::class)->selfAssign($record, SupportUi::actor()),
                        'Ticket asignado a ti',
                    )),
            ]);
    }

    /**
     * Condiciones de cada acceso rápido (las mismas que cuentan las tarjetas del panel de soporte).
     *
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public static function applyQuick(Builder $query, string $quick): Builder
    {
        $now = now();
        $soon = $now->copy()->addHours((int) config('support.soon_hours'));

        return match ($quick) {
            'sla_overdue' => $query->active()->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->whereNull('first_response_at')->where('first_response_due_at', '<', $now))
                ->orWhere('resolution_due_at', '<', $now)),
            'sla_soon' => $query->active()
                ->where(fn (Builder $q) => $q
                    ->where(fn (Builder $q) => $q->whereNotNull('first_response_at')->orWhereNull('first_response_due_at')->orWhere('first_response_due_at', '>=', $now))
                    ->where(fn (Builder $q) => $q->whereNull('resolution_due_at')->orWhere('resolution_due_at', '>=', $now)))
                ->where(fn (Builder $q) => $q
                    ->where(fn (Builder $q) => $q->whereNull('first_response_at')->where('first_response_due_at', '<=', $soon))
                    ->orWhere('resolution_due_at', '<=', $soon)),
            'waiting' => $query->where('status', TicketStatus::WaitingCustomer),
            'closing' => $query->where('status', TicketStatus::Resolved)
                ->whereNotNull('closes_at')->where('closes_at', '<=', $now->copy()->addHours((int) config('support.closing_hours'))),
            'resolved' => $query->where('status', TicketStatus::Resolved),
            default => $query,
        };
    }

    /** @return array{label: string, color: string, tooltip: ?string} */
    public static function slaState(Ticket $ticket): array
    {
        if ($ticket->isClosed() || $ticket->isResolved()) {
            return ['label' => '—', 'color' => 'gray', 'tooltip' => null];
        }

        $due = $ticket->first_response_at === null ? $ticket->first_response_due_at : $ticket->resolution_due_at;
        if (! $due) {
            return ['label' => 'Sin plazo', 'color' => 'gray', 'tooltip' => null];
        }

        $now = now();
        $short = $due->diffForHumans($now, CarbonInterface::DIFF_ABSOLUTE, true);
        $tooltip = 'Vence: '.$due->timezone(config('compliance.display_timezone'))->format('d/m/Y h:i A');

        if (app(TicketSlaService::class)->isBreached($ticket)) {
            return ['label' => 'Vencido · '.$short, 'color' => 'danger', 'tooltip' => $tooltip];
        }

        return $due->lte($now->copy()->addHours((int) config('support.soon_hours')))
            ? ['label' => 'Por vencer · '.$short, 'color' => 'warning', 'tooltip' => $tooltip]
            : ['label' => 'En plazo · '.$short, 'color' => 'success', 'tooltip' => $tooltip];
    }

    /**
     * Agentes que pueden atender el ticket (con permiso de soporte, activos y que no sean quien lo pidió). @return array<string, string>
     *
     * @return array<mixed>
     */
    public static function agentOptions(Ticket $ticket): array
    {
        return User::permission([Permission::SupportAgent->value, Permission::SupportManage->value])
            ->where('is_active', true)
            ->where('id', '!=', $ticket->requester_id)
            ->orderBy('name')->orderBy('lastname')->get()
            ->mapWithKeys(fn (User $u) => [(string) $u->getKey() => $u->fullName()])->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTickets::route('/'),
            'view' => ViewTicket::route('/{record}'),
        ];
    }
}
