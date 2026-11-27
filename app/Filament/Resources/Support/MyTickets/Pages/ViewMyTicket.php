<?php

namespace App\Filament\Resources\Support\MyTickets\Pages;

use App\Filament\Resources\Support\Concerns\CollectsCaptures;
use App\Filament\Resources\Support\MyTickets\MyTicketResource;
use App\Filament\Resources\Support\SupportUi;
use App\Models\Support\Ticket;
use App\Services\Support\TicketService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

/** Detalle del ticket para quien lo abrió: conversación pública, responder, calificar y ticket relacionado. */
class ViewMyTicket extends ViewRecord
{
    use CollectsCaptures;

    protected static string $resource = MyTicketResource::class;

    public function getTitle(): string
    {
        return "Ticket {$this->ticket()->code}";
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reply')->label('Responder')->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
                ->visible(fn () => Gate::allows('reply', $this->ticket()))
                ->modalSubmitActionLabel('Enviar respuesta')
                ->schema([
                    Textarea::make('body')->label('Mensaje')->required()->maxLength(10000)->rows(6),
                    SupportUi::attachments(),
                    SupportUi::captureTools(),
                ])
                ->mountUsing(SupportUi::resetCaptures())
                ->action(function (array $data, Action $action) {
                    if (! SupportUi::withinHourlyLimit('reply', 'hourly_reply_limit', 'hourly_replies')) {
                        $action->halt();
                    }

                    $ok = SupportUi::run(
                        fn () => app(TicketService::class)->reply($this->ticket(), SupportUi::actor(), (string) $data['body'], SupportUi::files($data, $this)),
                        'Respuesta enviada',
                    );
                    $ok ? $this->refreshTicket() : $action->halt();
                }),

            Action::make('rate')->label('Calificar la atención')->icon(Heroicon::OutlinedStar)->color('warning')
                ->visible(fn () => Gate::allows('rate', $this->ticket()))
                ->modalHeading('Tu ticket fue resuelto. ¿Cómo fue la atención?')
                ->schema([
                    ToggleButtons::make('rating')->label('Calificación')->required()->inline()
                        ->options([1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5']),
                    Textarea::make('comment')->label('Comentario (opcional)')->maxLength(2000)->rows(3),
                ])
                ->action(function (array $data, Action $action) {
                    $ok = SupportUi::run(
                        fn () => app(TicketService::class)->rate($this->ticket(), SupportUi::actor(), (int) $data['rating'], $data['comment'] ?? null),
                        'Gracias por calificar la atención',
                    );
                    $ok ? $this->refreshTicket() : $action->halt();
                }),

            SupportUi::createTicketAction('related', $this->ticket())
                ->visible(fn () => $this->ticket()->isClosed()),
        ];
    }

    private function ticket(): Ticket
    {
        $record = $this->getRecord();
        assert($record instanceof Ticket);

        return $record;
    }

    private function refreshTicket(): void
    {
        $this->ticket()->refresh();
    }
}
