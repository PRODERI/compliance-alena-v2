<?php

namespace App\Filament\Support;

use Illuminate\Support\Str;

/**
 * Títulos como se escriben en español: "Tipos de contraparte" y "Crear tipo de contraparte", no
 * "Tipos De Contraparte" ni "Crear Tipo De Contraparte" (Filament pone mayúscula a cada palabra).
 */
trait SpanishLabels
{
    public static function getTitleCaseModelLabel(): string
    {
        return static::getModelLabel();
    }

    public static function getTitleCasePluralModelLabel(): string
    {
        return Str::ucfirst(static::getPluralModelLabel());
    }
}
