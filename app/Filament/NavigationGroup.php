<?php

namespace App\Filament;

use Filament\Support\Contracts\HasLabel;

/**
 * Grupos del menú lateral, en este orden (Filament los ordena como los casos). Soporte y Configuración van además
 * al fondo del menú (resources/css/filament/app/theme.css).
 */
enum NavigationGroup: string implements HasLabel
{
    case DueDiligence = 'due_diligence';
    case Operation = 'operation';
    case Meetings = 'meetings';
    case Reports = 'reports';
    case Support = 'support';
    case Settings = 'settings';

    public function getLabel(): string
    {
        return match ($this) {
            self::DueDiligence => 'Debida Diligencia',
            self::Operation => 'Operación',
            self::Reports => 'Reportes',
            self::Meetings => 'Actas',
            self::Support => 'Soporte',
            self::Settings => 'Configuración',
        };
    }
}
