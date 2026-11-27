<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum MeetingModality: string implements HasLabel
{
    case Virtual = 'virtual';
    case Presencial = 'presencial';

    public function getLabel(): string
    {
        return match ($this) {
            self::Virtual => 'Virtual',
            self::Presencial => 'Presencial',
        };
    }
}
