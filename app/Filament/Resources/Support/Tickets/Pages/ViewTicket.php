<?php

namespace App\Filament\Resources\Support\Tickets\Pages;

use App\Enums\Support\CloseReason;
use App\Enums\Support\TicketPriority;
use App\Enums\Support\TicketStatus;
use App\Filament\Resources\Support\Concerns\CollectsCaptures;
use App\Filament\Resources\Support\SupportUi;
use App\Filament\Resources\Support\Tickets\TicketResource;
use App\Models\Support\CannedResponse;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Policies\Support\TicketPolicy;
use App\Services\Support\TicketAssignmentService;
use App\Services\Support\TicketService;
use App\Services\Support\TicketWorkflowService;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

/** Detalle del ticket para el equipo (v1: Support/Admin/TicketDetail). Cada acción la autoriza TicketPolicy. */
class ViewTicket extends ViewRecord
{
    use CollectsCaptures;

    protected static string $resource = TicketResource::class;

    public function getTitle(): string
    {
        return "Ticket {$this->ticket()->code}";
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('selfAssign')->label('Tomar ticket')->icon(Heroicon::OutlinedHandRaised)
                // Root pasa todas las reglas (Gate::before): sin esta condición vería "Tomar" en tickets que ya tienen agente.
                ->visible(fn () => $this->ticket()->assigned_to === null && $this->can('selfAssign'))
                ->action(fn () => $this->perform(
                    fn () => app(TicketAssignmentService::class)->selfAssign($this->ticket(), SupportUi::actor()),
                    'Ticket asignado a ti',
                )),

            Action::make('reply')->label('Responder')->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
                ->visible(fn () => $this->can('reply'))
                ->modalSubmitActionLabel('Enviar respuesta')
                ->schema([
                    Select::make('canned')->label('Respuesta predefinida')->placeholder('Ninguna')->live()
                        ->options(fn () => CannedResponse::query()->where('active', true)->orderBy('title')->pluck('title', 'id')->all())
                        ->afterStateUpdated(fn (?string $state, Set $set) => $state
                            ? $set('body', CannedResponse::query()->find($state)?->body)
                            : null)
                        ->dehydrated(false),
                    Textarea::make('body')->label('Mensaje al solicitante')->required()->maxLength(10000)->rows(6),
                    SupportUi::attachments(),
                    SupportUi::captureTools(),
                ])
                ->mountUsing(SupportUi::resetCaptures())
                ->action(fn (array $data, Action $action) => $this->perform(
                    fn () => app(TicketService::class)->reply($this->ticket(), SupportUi::actor(), (string) $data['body'], SupportUi::files($data, $this)),
                    'Respuesta enviada',
                    $action,
                )),

            Action::make('internalNote')->label('Nota interna')->icon(Heroicon::OutlinedLockClosed)->color('warning')
                ->visible(fn () => $this->can('addInternalNote'))
                ->modalDescription('Solo la ve el equipo de soporte.')
                ->schema([
                    Textarea::make('body')->label('Nota')->required()->maxLength(10000)->rows(5),
                    SupportUi::attachments(),
                    SupportUi::captureTools(),
                ])
                ->mountUsing(SupportUi::resetCaptures())
                ->action(fn (array $data, Action $action) => $this->perform(
                    fn () => app(TicketService::class)->reply($this->ticket(), SupportUi::actor(), (string) $data['body'], SupportUi::files($data, $this), true),
                    'Nota interna guardada',
                    $action,
                )),

            Action::make('resolve')->label('Resolver')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                ->visible(fn () => $this->can('work') && ! $this->ticket()->isResolved())
                ->modalDescription('Se envía al solicitante como respuesta y el ticket se cierra solo si no responde a tiempo.')
                ->schema([Textarea::make('note')->label('Solución')->required()->maxLength(10000)->rows(5)])
                ->action(fn (array $data, Action $action) => $this->perform(
                    fn () => app(TicketWorkflowService::class)->resolve($this->ticket(), SupportUi::actor(), (string) $data['note']),
                    'Ticket resuelto',
                    $action,
                )),

            ActionGroup::make([
                Action::make('assign')->label('Reasignar')->icon(Heroicon::OutlinedUserPlus)
                    ->visible(fn () => $this->can('assign'))
                    ->schema([
                        Select::make('agent')->label('Agente')->required()->searchable()
                            ->options(fn () => TicketResource::agentOptions($this->ticket())),
                    ])
                    ->action(function (array $data, Action $action) {
                        $agent = User::query()->find($data['agent']);
                        $this->perform(
                            fn () => $agent
                                ? app(TicketAssignmentService::class)->assign($this->ticket(), $agent, SupportUi::actor())
                                : throw new \DomainException('El usuario elegido no existe.'),
                            'Ticket reasignado',
                            $action,
                        );
                    }),

                Action::make('status')->label('Cambiar estado')->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn () => $this->can('work') && TicketWorkflowService::manualTargets($this->ticket()->status) !== [])
                    ->schema([
                        Select::make('status')->label('Nuevo estado')->required()
                            ->options(fn () => collect(TicketWorkflowService::manualTargets($this->ticket()->status))
                                ->mapWithKeys(fn (TicketStatus $s) => [$s->value => $s->label()])->all()),
                    ])
                    ->action(fn (array $data, Action $action) => $this->perform(
                        fn () => app(TicketWorkflowService::class)->setStatus($this->ticket(), TicketStatus::from($data['status']), SupportUi::actor()),
                        'Estado actualizado',
                        $action,
                    )),

                Action::make('priority')->label('Cambiar prioridad')->icon(Heroicon::OutlinedFlag)
                    ->visible(fn () => $this->can('work') && ! $this->ticket()->isResolved())
                    ->schema([
                        Select::make('priority')->label('Prioridad')->required()->options(TicketPriority::class)
                            ->default(fn () => $this->ticket()->priority),
                    ])
                    ->action(fn (array $data, Action $action) => $this->perform(
                        fn () => app(TicketWorkflowService::class)->setPriority($this->ticket(), $data['priority'] instanceof TicketPriority ? $data['priority'] : TicketPriority::from((string) $data['priority']), SupportUi::actor()),
                        'Prioridad actualizada',
                        $action,
                    )),

                Action::make('close')->label('Cerrar')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn () => $this->can('close'))
                    ->schema([
                        Select::make('reason')->label('Motivo')->required()->live()
                            ->options(fn () => collect([CloseReason::Spam, CloseReason::Duplicate, CloseReason::Admin])
                                ->when(! TicketPolicy::isManager(SupportUi::actor()), fn ($reasons) => $reasons->reject(CloseReason::Admin))
                                ->mapWithKeys(fn (CloseReason $r) => [$r->value => $r->label()])->all()),
                        Select::make('duplicate_of')->label('Ticket original')->required()->searchable()
                            ->helperText('Otros tickets del mismo solicitante.')
                            ->options(fn () => Ticket::query()
                                ->where('requester_id', $this->ticket()->requester_id)
                                ->whereKeyNot($this->ticket()->getKey())
                                ->latest('id')->limit(50)->get(['id', 'code', 'subject'])
                                ->mapWithKeys(fn (Ticket $t) => [$t->id => "{$t->code} · ".mb_strimwidth($t->subject, 0, 60, '…')])->all())
                            ->visible(fn (Get $get) => $get('reason') === CloseReason::Duplicate->value),
                    ])
                    ->action(fn (array $data, Action $action) => $this->perform(
                        fn () => app(TicketWorkflowService::class)->closeManually(
                            $this->ticket(),
                            SupportUi::actor(),
                            CloseReason::from($data['reason']),
                            isset($data['duplicate_of']) ? (int) $data['duplicate_of'] : null,
                        ),
                        'Ticket cerrado',
                        $action,
                    )),

                Action::make('reopen')->label('Reabrir')->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->visible(fn () => $this->can('reopen'))
                    ->requiresConfirmation()
                    ->action(fn (Action $action) => $this->perform(
                        fn () => app(TicketWorkflowService::class)->reopen($this->ticket(), SupportUi::actor()),
                        'Ticket reabierto',
                        $action,
                    )),
            ])->label('Más acciones')->button()->color('gray'),
        ];
    }

    private function can(string $ability): bool
    {
        return Gate::allows($ability, $this->ticket());
    }

    private function perform(Closure $operation, string $success, ?Action $action = null): void
    {
        if (SupportUi::run($operation, $success)) {
            $this->ticket()->refresh();

            return;
        }

        $action?->halt();
    }

    private function ticket(): Ticket
    {
        $record = $this->getRecord();
        assert($record instanceof Ticket);

        return $record;
    }
}
