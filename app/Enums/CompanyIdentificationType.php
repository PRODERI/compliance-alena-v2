<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Tipo de identificación de la empresa cliente (companies.type en v1). */
enum CompanyIdentificationType: string implements HasLabel
{
    case Cc = 'cc';
    case Ce = 'ce';
    case Nit = 'nit';
    case Pp = 'pp';
    case Ppt = 'ppt';
    case Pep = 'pep';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cc => 'Cédula de ciudadanía',
            self::Ce => 'Cédula de extranjería',
            self::Nit => 'NIT',
            self::Pp => 'Pasaporte',
            self::Ppt => 'PPT',
            self::Pep => 'PEP',
        };
    }
}
