<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Tipo de documento del evaluado. Mismos strings que el formulario de v1. */
enum DocumentType: string implements HasLabel
{
    case CedulaCiudadania = 'Cedula de Ciudadania';
    case Nit = 'NIT';
    case NitExtranjero = 'NIT Extranjero';
    case PermisoPermanencia = 'Permiso de Permanencia';
    case Pep = 'Personas expuestas políticamente';

    public function getLabel(): string
    {
        return match ($this) {
            self::CedulaCiudadania => 'Cédula de ciudadanía',
            self::Nit => 'NIT',
            self::NitExtranjero => 'NIT extranjero',
            self::PermisoPermanencia => 'Permiso de permanencia',
            self::Pep => 'Personas expuestas políticamente',
        };
    }
}
