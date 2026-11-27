<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Tipos de servicio. Mismos strings que service_requests.type_service en v1. */
enum ServiceType: string implements HasColor, HasLabel
{
    case DueDiligence = 'Debida Diligencia';
    case EnhancedDueDiligence = 'Debida Diligencia Intensificada';

    public function getLabel(): string
    {
        return $this->value;
    }

    public function getColor(): string
    {
        return match ($this) {
            self::DueDiligence => 'info',
            self::EnhancedDueDiligence => 'warning',
        };
    }
}
