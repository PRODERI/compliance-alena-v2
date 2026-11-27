<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Resultado de la solicitud. "Para revisión" no existía en el enum de MySQL de v1 (§1.3): aquí sí se guarda. */
enum ServiceRequestResult: string implements HasColor, HasLabel
{
    case Favorable = 'Favorable';
    case Unfavorable = 'Desfavorable';
    case Undefined = 'Sin Definir';
    case FavorableWithObservation = 'Favorable con observación';
    case UnderReview = 'Para revisión';

    public function getLabel(): string
    {
        return $this->value;
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Favorable => 'success',
            self::Unfavorable => 'danger',
            self::Undefined => 'gray',
            self::FavorableWithObservation => 'warning',
            self::UnderReview => 'info',
        };
    }
}
