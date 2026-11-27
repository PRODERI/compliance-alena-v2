<?php

namespace App\Services\Support;

use App\Enums\Support\CloseReason;
use App\Enums\Support\SupportPermission;
use App\Enums\Support\TicketStatus;
use App\Mail\Support\TicketMail;
use App\Models\Support\Message;
use App\Models\Support\Ticket;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Throwable;

/**
 * Punto único de notificaciones por correo del módulo de soporte.
 * Un correo en cola por destinatario; ningún fallo de envío se propaga al flujo que lo origina.
 * Nunca incluye notas internas, bitácora ni la nota de resolución.
 */
class TicketNotificationService
{
    private const QUOTE_LIMIT = 600;

    /** Descripción que viaja en el aviso de "nuevo ticket" al equipo. */
    private const DESCRIPTION_LIMIT = 1000;

    private const SUMMARY_LIMIT = 50;

    /** Confirmación al cliente con el código del ticket. */
    public function ticketCreated(Ticket $ticket): void
    {
        $this->safely(function () use ($ticket) {
            $this->toRequester($ticket, "[{$ticket->code}] Recibimos tu solicitud", 'Recibimos tu solicitud', [
                "Tu ticket {$ticket->code} fue creado correctamente.",
                "Asunto: {$ticket->subject}",
                'Te avisaremos por correo cuando haya novedades.',
            ]);
        });
    }

    /** Aviso a TODOS los usuarios con support.agent / support.manage (menos el solicitante). */
    public function newUnassigned(Ticket $ticket): void
    {
        $this->safely(function () use ($ticket) {
            $category = $ticket->category?->name;
            $requester = $ticket->requester?->fullName();
            $lines = array_values(array_filter([
                "Hay un nuevo ticket sin asignar: {$ticket->code}.",
                "Asunto: {$ticket->subject}",
                $category ? "Categoría: {$category}" : null,
                $requester ? "Solicitante: {$requester}" : null,
                ...$this->extraDataLines($ticket),
                'Lo que solicita:',
            ]));

            // La descripción va como cita para ver de qué trata sin abrir el ticket.
            $this->toTeam($this->team([SupportPermission::AGENT, SupportPermission::MANAGE], $ticket), $ticket,
                "[{$ticket->code}] Nuevo ticket sin asignar", 'Nuevo ticket sin asignar', $lines,
                Str::limit((string) $ticket->description, self::DESCRIPTION_LIMIT));
        });
    }

    /** Al cliente: avisa que su ticket ya fue tomado por el equipo. */
    public function ticketAssigned(Ticket $ticket): void
    {
        $this->safely(function () use ($ticket) {
            // Sin nombre del agente: el cliente solo sabe que su ticket ya tiene quien lo atienda.
            $this->toRequester($ticket, "[{$ticket->code}] Tu ticket fue asignado", 'Tu ticket fue asignado', [
                "Un agente de soporte atenderá tu ticket {$ticket->code}.",
                "Asunto: {$ticket->subject}",
            ]);
        });
    }

    /** Al cliente: cambio de estado (resuelto, cerrado y reabierto tienen su propio correo). */
    public function statusChanged(Ticket $ticket, TicketStatus $from): void
    {
        $this->safely(function () use ($ticket, $from) {
            $lines = [
                "El estado de tu ticket {$ticket->code} cambió de «{$from->label()}» a «{$ticket->status->label()}».",
                "Asunto: {$ticket->subject}",
            ];
            if ($ticket->status === TicketStatus::WaitingCustomer) {
                $lines[] = 'Necesitamos tu respuesta para continuar con la atención.';
            }

            $this->toRequester($ticket, "[{$ticket->code}] Cambió el estado de tu ticket", 'Cambió el estado de tu ticket', $lines);
        });
    }

    /** A la contraparte de quien responde. Nunca se llama para notas internas. */
    public function newReply(Ticket $ticket, Message $message): void
    {
        $this->safely(function () use ($ticket, $message) {
            if ($message->is_internal) {
                return;
            }

            $quote = Str::limit((string) $message->body, self::QUOTE_LIMIT);
            $subject = "[{$ticket->code}] Nueva respuesta en tu ticket";

            if ((string) $message->author_id === (string) $ticket->requester_id) {
                $agent = $ticket->agent;
                if ($agent) {
                    $this->send($agent, $this->teamMail($ticket, "[{$ticket->code}] El cliente respondió", 'El cliente respondió', [
                        "El cliente respondió en el ticket {$ticket->code}.",
                        "Asunto: {$ticket->subject}",
                    ], $quote));
                }

                return;
            }

            $this->toRequester($ticket, $subject, 'Nueva respuesta en tu ticket', [
                "El equipo de soporte respondió tu ticket {$ticket->code}.",
                "Asunto: {$ticket->subject}",
            ], $quote);
        });
    }

    /** Al cliente: resuelto, con la fecha límite para responder y aviso de calificación. */
    public function ticketResolved(Ticket $ticket): void
    {
        $this->safely(function () use ($ticket) {
            $limit = $ticket->closes_at?->copy()->timezone(config('app.timezone'))->format('d/m/Y H:i');

            $lines = ["Tu ticket {$ticket->code} fue marcado como resuelto.", "Asunto: {$ticket->subject}"];
            if ($limit) {
                $lines[] = "Si el problema persiste, responde antes del {$limit} y el ticket se reabrirá automáticamente; después se cerrará.";
            }
            $lines[] = 'Mientras el ticket esté resuelto, puedes calificar la atención recibida.';

            $this->toRequester($ticket, "[{$ticket->code}] Tu ticket fue resuelto", 'Tu ticket fue resuelto', $lines);
        });
    }

    /** Al agente asignado (o a todos los agentes si no hay asignado). */
    public function ticketReopened(Ticket $ticket): void
    {
        $this->safely(function () use ($ticket) {
            $count = (int) $ticket->reopened_count;
            $lines = [
                "El ticket {$ticket->code} fue reabierto por el cliente.",
                "Asunto: {$ticket->subject}",
                "Reaperturas: {$count}",
            ];
            $subject = "[{$ticket->code}] Ticket reabierto";

            $agent = $ticket->agent;
            $recipients = $agent ? collect([$agent]) : $this->team([SupportPermission::AGENT, SupportPermission::MANAGE], $ticket);

            $this->toTeam($recipients, $ticket, $subject, 'Ticket reabierto', $lines);
        });
    }

    /** Al cliente: cerrado (por tiempo, spam, duplicado o administrativo). */
    public function ticketClosed(Ticket $ticket): void
    {
        $this->safely(function () use ($ticket) {
            $reason = CloseReason::tryFrom((string) $ticket->close_reason);

            $why = match ($reason) {
                CloseReason::AutoTimeout => "Tu ticket {$ticket->code} se cerró porque venció el plazo para tu respuesta.",
                CloseReason::Spam => "Tu ticket {$ticket->code} se cerró porque fue identificado como spam.",
                CloseReason::Duplicate => "Tu ticket {$ticket->code} se cerró porque ya se atiende en otro ticket.",
                CloseReason::Admin => "Tu ticket {$ticket->code} fue cerrado por el equipo de soporte.",
                default => "Tu ticket {$ticket->code} fue cerrado.",
            };

            $this->toRequester($ticket, "[{$ticket->code}] Tu ticket fue cerrado", 'Tu ticket fue cerrado', [
                $why,
                "Asunto: {$ticket->subject}",
                'Si el problema continúa, crea un nuevo ticket relacionado con este.',
            ]);
        });
    }

    /** Al cliente, antes del cierre automático. */
    public function closeReminder(Ticket $ticket): void
    {
        $this->safely(function () use ($ticket) {
            $limit = $ticket->closes_at?->copy()->timezone(config('app.timezone'))->format('d/m/Y H:i');

            $this->toRequester($ticket, "[{$ticket->code}] Tu ticket se cerrará pronto", 'Tu ticket se cerrará pronto', [
                $limit
                    ? "Tu ticket {$ticket->code} se cerrará el {$limit}."
                    : "Tu ticket {$ticket->code} se cerrará pronto.",
                "Asunto: {$ticket->subject}",
                'Si necesitas más ayuda, responde antes de esa fecha.',
            ]);
        });
    }

    /**
     * A los supervisores: tickets sin asignar pasado el umbral.
     *
     * @param  Collection<int, mixed>  $tickets
     */
    public function unassignedEscalation(Collection $tickets): void
    {
        $this->safely(fn () => $this->summary(
            $this->team([SupportPermission::MANAGE]), $tickets,
            '[Soporte] Tickets sin asignar', 'Tickets sin asignar',
            'Estos tickets siguen sin asignar pasado el tiempo permitido:'
        ));
    }

    /**
     * A los agentes: resumen horario de tickets que siguen sin asignar.
     *
     * @param  Collection<int, mixed>  $tickets
     */
    public function unassignedDigest(Collection $tickets): void
    {
        $this->safely(fn () => $this->summary(
            $this->team([SupportPermission::AGENT, SupportPermission::MANAGE]), $tickets,
            '[Soporte] Resumen de tickets sin asignar', 'Tickets sin asignar',
            'Estos tickets siguen sin asignar:'
        ));
    }

    /** A los supervisores: un ticket superó el máximo de reaperturas. */
    public function tooManyReopens(Ticket $ticket): void
    {
        $this->safely(function () use ($ticket) {
            $count = (int) $ticket->reopened_count;
            $this->toTeam($this->team([SupportPermission::MANAGE], $ticket), $ticket,
                "[{$ticket->code}] Demasiadas reaperturas", 'Demasiadas reaperturas', [
                    "El ticket {$ticket->code} superó el máximo de reaperturas ({$count}).",
                    "Asunto: {$ticket->subject}",
                ]);
        });
    }

    /**
     * A los agentes: tickets huérfanos tras quitarle support.agent a alguien.
     *
     * @param  Collection<int, mixed>  $tickets
     */
    public function ticketsOrphaned(Collection $tickets): void
    {
        $this->safely(fn () => $this->summary(
            $this->team([SupportPermission::AGENT, SupportPermission::MANAGE]), $tickets,
            '[Soporte] Tickets sin responsable', 'Tickets sin responsable',
            'Estos tickets quedaron sin responsable y necesitan asignación:'
        ));
    }

    /**
     * Usuarios con alguno de los permisos (directo o por rol), sin el solicitante del ticket.
     *
     * @param  array<int, string>  $permissions
     * @return Collection<int, User>
     */
    private function team(array $permissions, ?Ticket $excludeRequesterOf = null): Collection
    {
        $existing = Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $permissions)
            ->pluck('name')
            ->all();

        if ($existing === []) {
            return collect();
        }

        $users = User::permission($existing)->get();

        return $excludeRequesterOf
            ? $users->reject(fn (User $u) => $excludeRequesterOf->isRequester($u))->values()
            : $users;
    }

    /** @param  array<int, string>  $lines */
    private function toRequester(Ticket $ticket, string $subject, string $heading, array $lines, ?string $quote = null): void
    {
        $requester = $ticket->requester;
        if (! $requester) {
            return;
        }

        $this->send($requester, new TicketMail($subject, $heading, $lines, 'Ver mi ticket', $this->link("/soporte/{$ticket->id}"), $quote));
    }

    /** @param  array<int, string>  $lines */
    private function teamMail(Ticket $ticket, string $subject, string $heading, array $lines, ?string $quote = null): TicketMail
    {
        return new TicketMail($subject, $heading, $lines, 'Abrir ticket', $this->link("/soporte/admin/ticket/{$ticket->id}"), $quote);
    }

    /**
     * @param  iterable<User>  $recipients
     * @param  array<int, string>  $lines
     */
    private function toTeam(iterable $recipients, Ticket $ticket, string $subject, string $heading, array $lines, ?string $quote = null): void
    {
        foreach ($this->unique($recipients) as $user) {
            $this->send($user, $this->teamMail($ticket, $subject, $heading, $lines, $quote));
        }
    }

    /**
     * Campos adicionales que llenó el solicitante, con la etiqueta de la categoría ("Pantalla: Solicitudes").
     *
     * @return array<int, string>
     */
    private function extraDataLines(Ticket $ticket): array
    {
        $labels = collect((array) $ticket->category?->form_fields)
            ->mapWithKeys(fn ($f) => [(string) ($f['key'] ?? '') => (string) ($f['label'] ?? $f['key'] ?? '')]);

        return collect((array) $ticket->extra_data)
            ->filter(fn ($value) => is_scalar($value) && trim((string) $value) !== '')
            ->map(fn ($value, $key) => ($labels[$key] ?? $key).': '.Str::limit(trim((string) $value), 200))
            ->values()
            ->all();
    }

    /**
     * Resumen por destinatario, sin los tickets que él mismo creó.
     *
     * @param  Collection<int, mixed>  $recipients
     * @param  Collection<int, mixed>  $tickets
     */
    private function summary(Collection $recipients, Collection $tickets, string $subject, string $heading, string $intro): void
    {
        foreach ($this->unique($recipients) as $user) {
            $mine = $tickets->reject(fn (Ticket $t) => $t->isRequester($user))->values();
            if ($mine->isEmpty()) {
                continue;
            }

            $lines = [$intro];
            foreach ($mine->take(self::SUMMARY_LIMIT) as $t) {
                $lines[] = "{$t->code}: {$t->subject}";
            }
            if ($mine->count() > self::SUMMARY_LIMIT) {
                $lines[] = 'y '.($mine->count() - self::SUMMARY_LIMIT).' más';
            }

            $this->send($user, new TicketMail($subject, $heading, $lines, 'Ver tickets', $this->link('/soporte/admin')));
        }
    }

    /**
     * @param  iterable<mixed>  $users
     * @return array<string, User> Un usuario por correo.
     */
    private function unique(iterable $users): array
    {
        $byEmail = [];
        foreach ($users as $user) {
            $email = trim((string) $user->email);
            if ($email !== '') {
                $byEmail[Str::lower($email)] ??= $user;
            }
        }

        return $byEmail;
    }

    /** Encola un correo; un fallo con este destinatario no afecta a los demás. */
    private function send(User $user, TicketMail $mail): void
    {
        $email = trim((string) $user->email);
        if ($email === '') {
            return;
        }

        try {
            Mail::to($email)->queue($mail);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Enlaces de correo: siempre sobre APP_URL, nunca sobre la cabecera Host de la petición. */
    private function link(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }
}
