<?php

namespace App\Filament\Support;

use App\Support\PasswordPolicy;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;

/** Lista de requisitos de la contraseña que se pone en verde a medida que se cumplen (perfil y restablecer). */
class PasswordRequirements
{
    public static function make(string $password = 'password', string $confirmation = 'passwordConfirmation'): View
    {
        return View::make('filament.components.password-requirements')->columnSpanFull()
            ->viewData(fn (Get $get) => ['checks' => PasswordPolicy::checks($get($password), $get($confirmation))]);
    }
}
