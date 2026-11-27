<?php

namespace App\Filament\Support;

use Filament\Support\Icons\Heroicon;

/** Ícono que acompaña a cada color del semáforo, para que el estado no dependa solo del color. */
final class Semaforo
{
    public static function icon(?string $color): ?Heroicon
    {
        return match ($color) {
            'success' => Heroicon::OutlinedCheckCircle,
            'warning' => Heroicon::OutlinedExclamationCircle,
            'danger' => Heroicon::OutlinedExclamationTriangle,
            default => null,
        };
    }
}
