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

    /** Semáforo: en curso = amarillo, realizada = verde; rechazada o cancelada en gris (el rojo es para alertas). */
    public function getColor(): string
    {
        return match ($this) {
            self::Pending, self::InProcess, self::Intensified => 'warning',
            self::Done => 'success',
            self::Cancelled, self::CancelledByClient, self::Rejected => 'gray',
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
     */
    public function canTransitionTo(self $next): bool
    {
        if ($next === self::Pending) {
            return $this !== self::Pending;
        }

        return in_array($next, match ($this) {
            self::Pending => [self::InProcess, self::Rejected, self::Cancelled, self::CancelledByClient],
            self::InProcess => [self::Done, self::Intensified, self::Cancelled],
            self::Intensified => [self::Done, self::Cancelled],
            self::Done, self::Cancelled, self::CancelledByClient, self::Rejected => [],
        }, true);
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Done, self::Cancelled, self::CancelledByClient, self::Rejected], true);
    }
}
