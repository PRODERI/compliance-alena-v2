<?php

namespace App\Enums;

use Carbon\CarbonInterface;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Vigencia de una debida diligencia desde su fecha de solicitud (v1: columna "Vencimiento"); meses en config. */
enum RequestValidity: string implements HasColor, HasLabel
{
    case Valid = 'valid';
    case ExpiringSoon = 'expiring_soon';
    case Expired = 'expired';

    public static function for(CarbonInterface $requestedAt): self
    {
        $months = (int) $requestedAt->diffInMonths(now());

        return match (true) {
            $months >= (int) config('compliance.requests.validity_months') => self::Expired,
            $months >= (int) config('compliance.requests.validity_warning_months') => self::ExpiringSoon,
            default => self::Valid,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Valid => 'Vigente',
            self::ExpiringSoon => 'Próximo a vencer',
            self::Expired => 'Vencido',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Valid => 'success',
            self::ExpiringSoon => 'warning',
            self::Expired => 'danger',
        };
    }
}
