<?php

namespace App\Filament\Support;

use Illuminate\Contracts\Support\Htmlable;

/**
 * Una línea de ayuda debajo del título de la pantalla, en palabras sencillas. La página define
 * `protected static string $help` con su clave en lang/es/ui.php (ui.pages.<clave>).
 */
trait HasHelpText
{
    public function getSubheading(): string|Htmlable|null
    {
        return __('ui.pages.'.static::$help);
    }
}
