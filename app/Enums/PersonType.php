<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PersonType: string implements HasLabel
{
    case Natural = 'Natural';
    case Juridica = 'Juridica';

    public function getLabel(): string
    {
        return match ($this) {
            self::Natural => 'Natural',
            self::Juridica => 'Jurídica',
        };
    }
}
