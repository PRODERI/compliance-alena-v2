<?php

namespace App\Policies\Support;

use App\Enums\Support\SupportPermission;
use App\Models\Support\Ticket;
use App\Models\User;

/**
 * Reglas de acceso del módulo de soporte.
 *
 * - Cualquier usuario autenticado es "cliente": solo ve y gestiona SUS tickets.
 * - Los permisos support.* solo habilitan funciones del equipo.
 * - Nadie atiende un ticket que él mismo creó, ni siendo supervisor.
 */
class TicketPolicy
{
    public static function isAgent(User $user): bool
    {
        return $user->can(SupportPermission::AGENT) || $user->can(SupportPermission::MANAGE);
    }

    public static function isManager(User $user): bool
    {
        return $user->can(SupportPermission::MANAGE);
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function view(User $user, Ticket $ticket): bool
    {
        return $ticket->isRequester($user) || self::isAgent($user);
    }

    /** Notas internas y bitácora completa: solo el equipo, y nunca sobre su propio ticket. */
    public function viewInternal(User $user, Ticket $ticket): bool
    {
        return self::isAgent($user) && ! $ticket->isRequester($user);
    }

    public function reply(User $user, Ticket $ticket): bool
    {
        if ($ticket->isClosed()) {
            return false;
        }

        if ($ticket->isRequester($user)) {
            return true;
        }

        // Respuesta pública del equipo: solo el agente asignado o un supervisor
        // (evita fijar la primera respuesta del SLA desde un ticket ajeno o sin asignar).
        return $this->work($user, $ticket);
    }

    public function addInternalNote(User $user, Ticket $ticket): bool
    {
        return ! $ticket->isClosed() && self::isAgent($user) && ! $ticket->isRequester($user);
    }

    /** Tomar un ticket sin asignar. */
    public function selfAssign(User $user, Ticket $ticket): bool
    {
        return self::isAgent($user)
            && ! $ticket->isRequester($user)
            && ! $ticket->isClosed()
            && $ticket->assigned_to === null;
    }

    /** Reasignar a otro agente. */
    public function assign(User $user, Ticket $ticket): bool
    {
        return self::isManager($user) && ! $ticket->isRequester($user) && ! $ticket->isClosed();
    }

    /** Cambiar estado, prioridad o resolver: el agente asignado o un supervisor. */
    public function work(User $user, Ticket $ticket): bool
    {
        if ($ticket->isClosed() || ! self::isAgent($user)) {
            return false;
        }

        if ($ticket->isRequester($user)) {
            return false;
        }

        if (self::isManager($user)) {
            return true;
        }

        return (string) $ticket->assigned_to === (string) $user->getKey();
    }

    /** Cierre manual (spam/duplicado) o administrativo. */
    public function close(User $user, Ticket $ticket): bool
    {
        return $this->work($user, $ticket);
    }

    /** Reapertura manual por excepción. */
    public function reopen(User $user, Ticket $ticket): bool
    {
        return self::isManager($user)
            && ! $ticket->isRequester($user)
            && ($ticket->isClosed() || $ticket->isResolved());
    }

    public function rate(User $user, Ticket $ticket): bool
    {
        return $ticket->isRequester($user) && $ticket->isResolved() && $ticket->rating === null;
    }

    public function downloadAttachment(User $user, Ticket $ticket): bool
    {
        return $this->view($user, $ticket);
    }
}
