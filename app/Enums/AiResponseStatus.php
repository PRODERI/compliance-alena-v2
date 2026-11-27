<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AiResponseStatus: string implements HasColor, HasLabel
{
    case Pending = 'Pendiente';
    case Approved = 'Aprobada';
    case Rejected = 'Rechazada';

    public function getLabel(): string
    {
        return $this->value;
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
        };
    }
}
