<?php

namespace App\Filament;

use Filament\Support\Contracts\HasLabel;

enum NavigationGroup: string implements HasLabel
{
    case DueDiligence = 'due_diligence';
    case Operation = 'operation';
    case Reports = 'reports';
    case Meetings = 'meetings';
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
