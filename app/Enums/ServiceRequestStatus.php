<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Estado de la solicitud. Mismos strings que service_requests.status en v1. */
enum ServiceRequestStatus: string implements HasColor, HasIcon, HasLabel
{
    case Pending = 'Pendiente';
    case InProcess = 'En proceso';
    case Done = 'Realizado';
    case Cancelled = 'Cancelada';
    case Intensified = 'Intensificada';
    case CancelledByClient = 'Cancelada por el cliente';
    case Rejected = 'Rechazada';

    public function getLabel(): string
    {
        return $this->value;
    }

    /** Semáforo de la marca: realizada = verde, en curso = amarillo, rechazada o cancelada = rojo. */
    public function getColor(): string
    {
        return match ($this) {
            self::Pending, self::InProcess, self::Intensified => 'warning',
            self::Done => 'success',
            self::Cancelled, self::CancelledByClient, self::Rejected => 'danger',
        };
    }

    /** El color nunca va solo: cada estado lleva su ícono. */
    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Pending => Heroicon::OutlinedClock,
            self::InProcess => Heroicon::OutlinedArrowPath,
            self::Intensified => Heroicon::OutlinedMagnifyingGlassPlus,
            self::Done => Heroicon::OutlinedCheckCircle,
            self::Cancelled, self::CancelledByClient, self::Rejected => Heroicon::OutlinedXCircle,
        };
    }

    /**
     * Transiciones permitidas, replicadas de las acciones de v1. Además del flujo normal, el operador
     * puede "Devolver al inicio" (cualquier estado → Pendiente) y cancelar una solicitud en curso.
     * A diferencia de v1, solo se rechaza una solicitud En proceso: primero hay que tomarla.
     */
    public function canTransitionTo(self $next): bool
    {
        if ($next === self::Pending) {
            return $this !== self::Pending;
        }

        return in_array($next, match ($this) {
            self::Pending => [self::InProcess, self::Cancelled, self::CancelledByClient],
            self::InProcess => [self::Done, self::Intensified, self::Rejected, self::Cancelled],
            self::Intensified => [self::Done, self::Cancelled],
            self::Rejected => [self::InProcess, self::CancelledByClient],
            self::Done, self::Cancelled, self::CancelledByClient => [],
        }, true);
    }

    /**
     * Mientras la solicitud está en alguno de estos estados no se puede crear otra de la misma persona: se
     * corrige o se espera. Realizada (consulta repetida, p. ej. anual) y cancelada sí dejan crear otra.
     */
    public function blocksNewRequest(): bool
    {
        return in_array($this, [self::Pending, self::InProcess, self::Intensified, self::Rejected], true);
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Done, self::Cancelled, self::CancelledByClient, self::Rejected], true);
    }
}
