<?php

namespace App\Services\Support;

use App\Enums\Support\TicketStatus;
use App\Models\Support\Attachment;
use App\Models\Support\AttentionLog;
use App\Models\Support\Category;
use App\Models\Support\Message;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Services\Support\Concerns\NotifiesAfterCommit;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Casos de uso del cliente (y respuestas del equipo): crear, responder y calificar.
 * Autoriza con TicketPolicy, valida reglas con DomainException (mensajes aptos para mostrar)
 * y notifica solo después de confirmar la transacción.
 */
class TicketService
{
    use NotifiesAfterCommit;

    private const SUBJECT_MAX = 150;

    private const DESCRIPTION_MIN = 20;

    private const BODY_MAX = 10000;

    private const EXTRA_MAX = 2000;

    private const COMMENT_MAX = 2000;

    public function __construct(
        private readonly TicketSlaService $sla,
        private readonly TicketAttachmentService $attachments,
        private readonly TicketEventRecorder $events,
        private readonly TicketWorkflowService $workflow,
        private readonly TicketNotificationService $notifications,
    ) {}

    /**
     * @param  array{category_id?: mixed, subject?: mixed, description?: mixed, extra_data?: mixed, related_ticket_id?: mixed}  $data
     * @param  array<int, UploadedFile>  $files
     */
    public function create(User $requester, array $data, array $files = []): Ticket
    {
        Gate::forUser($requester)->authorize('create', Ticket::class);

        $category = Category::active()->find((int) ($data['category_id'] ?? 0));
        if (! $category) {
            throw new \DomainException('La categoría seleccionada no está disponible.');
        }

        $subject = trim((string) ($data['subject'] ?? ''));
        if ($subject === '' || mb_strlen($subject) > self::SUBJECT_MAX) {
            throw new \DomainException('El asunto es obligatorio y no puede superar los '.self::SUBJECT_MAX.' caracteres.');
        }

        $description = trim((string) ($data['description'] ?? ''));
        if (mb_strlen($description) < self::DESCRIPTION_MIN || mb_strlen($description) > self::BODY_MAX) {
            throw new \DomainException('La descripción debe tener entre '.self::DESCRIPTION_MIN.' y '.self::BODY_MAX.' caracteres.');
        }

        $extra = $this->validateExtraData($category, (array) ($data['extra_data'] ?? []));
        $relatedId = $this->validateRelated($requester, $data['related_ticket_id'] ?? null);

        /** @var Collection<int, Attachment> $stored */
        $stored = collect();

        try {
            return DB::transaction(function () use ($requester, $category, $subject, $description, $extra, $relatedId, $files, &$stored) {
                $now = now();

                $ticket = new Ticket([
                    'requester_id' => $requester->getKey(),
                    'category_id' => $category->getKey(),
                    'subject' => $subject,
                    'description' => $description,
                    'extra_data' => $extra ?: null,
                    'related_ticket_id' => $relatedId,
                ]);
                $ticket->forceFill([
                    'status' => TicketStatus::Open,
                    'priority' => null,
                    'first_response_due_at' => $this->sla->firstResponseDue($category, $now),
                    'last_activity_at' => $now,
                ])->save();

                $ticket->forceFill(['code' => 'TCK-'.str_pad((string) $ticket->getKey(), 6, '0', STR_PAD_LEFT)])->save();

                if ($files) {
                    $stored = $this->attachments->store($ticket, null, $requester, $files);
                }

                $this->events->record($ticket, $requester, 'created', null, null, array_filter(['related_ticket_id' => $relatedId]));

                $this->notify(fn ($n) => $n->ticketCreated($ticket));
                $this->notify(fn ($n) => $n->newUnassigned($ticket));

                return $ticket;
            });
        } catch (Throwable $e) {
            $this->attachments->discard($stored);

            throw $e;
        }
    }

    /**
     * Responde en el ticket (público o nota interna). Si el cliente responde con el ticket
     * resuelto y dentro de la ventana, se reabre solo. Un ticket cerrado no admite respuestas.
     *
     * @param  array<int, UploadedFile>  $files
     */
    public function reply(Ticket $ticket, User $actor, string $body, array $files = [], bool $internal = false): Message
    {
        $ability = $internal ? 'addInternalNote' : 'reply';

        // Primero "ver": un ajeno no debe enterarse del estado del ticket.
        Gate::forUser($actor)->authorize('view', $ticket);

        if ($ticket->isClosed()) {
            throw $this->closedError();
        }

        Gate::forUser($actor)->authorize($ability, $ticket);

        $body = trim($body);
        if ($body === '' || mb_strlen($body) > self::BODY_MAX) {
            throw new \DomainException('El mensaje es obligatorio y no puede superar los '.self::BODY_MAX.' caracteres.');
        }

        $stored = collect();

        try {
            return DB::transaction(function () use ($ticket, $actor, $body, $files, $internal, $ability, &$stored) {
                $ticket = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());

                if ($ticket->isClosed()) {
                    throw $this->closedError();
                }
                // Se repite con la fila bloqueada: el ticket pudo reasignarse mientras tanto.
                Gate::forUser($actor)->authorize($ability, $ticket);

                $isCustomer = $ticket->isRequester($actor);
                $reopen = false;

                if ($isCustomer && $ticket->isResolved()) {
                    if (! $ticket->closes_at || $ticket->closes_at->lte(now())) {
                        throw new \DomainException('El plazo para responder este ticket venció. Crea un ticket nuevo relacionado.');
                    }
                    $reopen = true;
                }

                $message = Message::create([
                    'ticket_id' => $ticket->getKey(),
                    'author_id' => $actor->getKey(),
                    'body' => $body,
                    'is_internal' => $internal,
                ]);

                if ($files) {
                    $stored = $this->attachments->store($ticket, $message, $actor, $files);
                }

                $this->events->record($ticket, $actor, $internal ? 'internal_note' : 'replied', null, null, ['message_id' => $message->getKey()]);

                if ($reopen) {
                    $this->workflow->applyReopen($ticket, $actor);
                } elseif (! $internal) {
                    $this->applyReplyEffects($ticket, $actor, $isCustomer);
                }

                if (! $internal) {
                    $this->notify(fn ($n) => $n->newReply($ticket, $message));
                }

                return $message;
            });
        } catch (Throwable $e) {
            $this->attachments->discard($stored);

            throw $e;
        }
    }

    /** Calificación 1–5 del cliente mientras el ticket está resuelto (una sola vez). */
    public function rate(Ticket $ticket, User $actor, int $rating, ?string $comment = null): void
    {
        Gate::forUser($actor)->authorize('rate', $ticket);

        if ($rating < 1 || $rating > 5) {
            throw new \DomainException('La calificación debe estar entre 1 y 5.');
        }

        $comment = $comment === null ? null : trim($comment);
        if ($comment !== null && mb_strlen($comment) > self::COMMENT_MAX) {
            throw new \DomainException('El comentario no puede superar los '.self::COMMENT_MAX.' caracteres.');
        }

        DB::transaction(function () use ($ticket, $actor, $rating, $comment) {
            // UPDATE condicional: dos calificaciones simultáneas o una tardía no pasan.
            $updated = Ticket::query()
                ->whereKey($ticket->getKey())
                ->where('status', TicketStatus::Resolved->value)
                ->whereNull('rating')
                ->update(['rating' => $rating, 'rating_comment' => $comment === '' ? null : $comment]);

            if ($updated === 0) {
                throw new \DomainException('Este ticket ya no se puede calificar.');
            }

            AttentionLog::query()->where('ticket_id', $ticket->getKey())->latest('id')->first()?->update(['rating' => $rating]);

            $this->events->record($ticket, $actor, 'rated', null, (string) $rating);
        });
    }

    /** Efectos de una respuesta pública sobre el estado del ticket. */
    private function applyReplyEffects(Ticket $ticket, User $actor, bool $isCustomer): void
    {
        $from = $ticket->status;
        $attrs = ['last_activity_at' => now()];

        if ($isCustomer) {
            if ($from === TicketStatus::WaitingCustomer) {
                $attrs['status'] = TicketStatus::InProgress;
            }
        } else {
            if ($ticket->first_response_at === null) {
                $attrs['first_response_at'] = now();
            }
            if ($from === TicketStatus::Assigned) {
                $attrs['status'] = TicketStatus::InProgress;
            }
        }

        $ticket->forceFill($attrs)->save();

        if ($ticket->status !== $from) {
            $this->events->record($ticket, $actor, 'status_changed', $from->value, $ticket->status->value);
        }
    }

    private function closedError(): \DomainException
    {
        return new \DomainException('Este ticket está cerrado. Crea un ticket nuevo relacionado para continuar.');
    }

    /**
     * Valida los campos adicionales contra la definición de la categoría y descarta claves desconocidas.
     *
     * @param  array<mixed>  $input
     * @return array<string, string|int|float>
     */
    private function validateExtraData(Category $category, array $input): array
    {
        $clean = [];

        foreach ((array) $category->form_fields as $field) {
            $key = (string) ($field['key'] ?? '');
            $label = (string) ($field['label'] ?? $key);
            $type = (string) ($field['type'] ?? 'text');
            $value = $input[$key] ?? null;
            $value = is_string($value) ? trim($value) : $value;

            if ($value === null || $value === '') {
                if (! empty($field['required'])) {
                    throw new \DomainException("El campo «{$label}» es obligatorio.");
                }

                continue;
            }

            if (! is_scalar($value)) {
                throw new \DomainException("El campo «{$label}» no es válido.");
            }
            $value = (string) $value;

            if (mb_strlen($value) > self::EXTRA_MAX) {
                throw new \DomainException("El campo «{$label}» no puede superar los ".self::EXTRA_MAX.' caracteres.');
            }

            $clean[$key] = match ($type) {
                'number' => is_numeric($value) ? $value + 0 : throw new \DomainException("El campo «{$label}» debe ser un número."),
                'email' => filter_var($value, FILTER_VALIDATE_EMAIL) ?: throw new \DomainException("El campo «{$label}» debe ser un correo válido."),
                'date' => $this->validDate($value, $label),
                'select' => in_array($value, array_map('strval', (array) ($field['options'] ?? [])), true)
                    ? $value
                    : throw new \DomainException("El valor elegido en «{$label}» no es una opción válida."),
                default => $value,
            };
        }

        return $clean;
    }

    private function validDate(string $value, string $label): string
    {
        try {
            $date = Carbon::createFromFormat('Y-m-d', $value);
        } catch (Throwable) {
            $date = false;
        }

        if (! $date || $date->format('Y-m-d') !== $value) {
            throw new \DomainException("El campo «{$label}» debe ser una fecha válida (AAAA-MM-DD).");
        }

        return $value;
    }

    /** El ticket relacionado debe ser un ticket CERRADO del mismo solicitante. */
    private function validateRelated(User $requester, mixed $relatedId): ?int
    {
        if ($relatedId === null || $relatedId === '' || $relatedId === 0 || $relatedId === '0') {
            return null;
        }

        $related = Ticket::query()->ownedBy($requester)->find((int) $relatedId);

        if (! $related || ! $related->isClosed()) {
            throw new \DomainException('El ticket relacionado no es válido.');
        }

        return (int) $related->getKey();
    }
}
