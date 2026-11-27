<?php

namespace App\Services\Support;

use App\Enums\Support\CloseReason;
use App\Enums\Support\TicketPriority;
use App\Enums\Support\TicketStatus;
use App\Models\Support\Attachment;
use App\Models\Support\Event;
use App\Models\Support\Message;
use App\Models\Support\Ticket;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Conversación e historial de un ticket según quién mira (v1: TicketDetail del cliente y del equipo).
 * Quien no puede ver lo interno no recibe notas internas ni los movimientos internos del equipo.
 */
class TicketConversation
{
    public function __construct(private readonly Ticket $ticket, private readonly User $viewer) {}

    public function internal(): bool
    {
        return Gate::forUser($this->viewer)->allows('viewInternal', $this->ticket);
    }

    /**
     * Adjuntos de la solicitud inicial (los que se subieron al crear el ticket, sin mensaje).
     *
     * @return list<array{name: string, url: string}>
     */
    public function initialAttachments(): array
    {
        return $this->ticket->attachments()->whereNull('message_id')->orderBy('id')->get()
            ->map(fn (Attachment $file) => ['name' => $file->original_name, 'url' => route('support.attachments.download', $file)])
            ->values()->all();
    }

    /** @return Collection<int, array{author: string, mine: bool, internal: bool, at: ?Carbon, body: string, attachments: array<int, array{name: string, url: string}>}> */
    public function messages(): Collection
    {
        $internal = $this->internal();

        return $this->ticket->messages()
            ->with(['author', 'attachments'])
            ->when(! $internal, fn ($q) => $q->where('is_internal', false))
            ->oldest()->oldest('id')->get()
            ->map(function (Message $message) use ($internal): array {
                $mine = (string) $message->author_id === (string) $this->viewer->getKey();
                $team = (string) $message->author_id !== (string) $this->ticket->requester_id;

                return [
                    'author' => (string) match (true) {
                        $mine => __('support.you'),
                        $team && ! $internal => __('support.team'),
                        default => $message->author?->fullName() ?? __('support.system'),
                    },
                    'mine' => $mine,
                    'internal' => $message->is_internal,
                    'at' => $message->created_at,
                    'body' => $message->body,
                    'attachments' => $message->attachments->map(fn ($file) => [
                        'name' => $file->original_name,
                        'url' => route('support.attachments.download', $file),
                    ])->values()->all(),
                ];
            });
    }

    /** @return Collection<int, array{label: string, detail: ?string, actor: ?string, at: Carbon, kind: string}> */
    public function timeline(): Collection
    {
        $internal = $this->internal();
        $labels = (array) __($internal ? 'support.events' : 'support.client_events');

        return $this->ticket->events()->with('actor')
            ->when(! $internal, fn ($q) => $q->whereIn('type', array_keys($labels)))
            ->oldest()->oldest('id')->get()
            ->map(fn (Event $event): array => [
                'label' => (string) ($labels[$event->type] ?? ucfirst(str_replace('_', ' ', $event->type))),
                'detail' => $this->detail($event, $internal),
                'actor' => $internal ? (string) ($event->actor?->fullName() ?? __('support.system')) : null,
                'at' => $event->created_at,
                'kind' => (string) $event->type,
            ]);
    }

    private function detail(Event $event, bool $internal): ?string
    {
        return match ($event->type) {
            'status_changed' => $this->transition($event, fn (?string $v) => TicketStatus::tryFrom((string) $v)?->label(), $internal),
            'priority_changed' => $this->transition($event, fn (?string $v) => TicketPriority::tryFrom((string) $v)?->label(), $internal),
            'rated' => $event->to_value ? $event->to_value.' / 5' : null,
            'closed' => ($reason = CloseReason::tryFrom((string) ($event->meta['reason'] ?? ''))) ? 'Motivo: '.$reason->label() : null,
            default => null,
        };
    }

    /** @param  \Closure(?string): ?string  $name */
    private function transition(Event $event, \Closure $name, bool $internal): ?string
    {
        $to = $name($event->to_value);
        if (! $internal) {
            return $to;
        }

        $from = $name($event->from_value);

        return $from || $to ? ($from ?? '—').' → '.($to ?? '—') : null;
    }
}
