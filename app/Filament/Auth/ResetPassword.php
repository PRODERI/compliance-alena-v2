<?php

namespace App\Filament\Auth;

use App\Filament\Support\PasswordRequirements;
use Filament\Auth\Pages\PasswordReset\ResetPassword as BaseResetPassword;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;

/**
 * Elegir contraseña (enlace de restablecer y de bienvenida a usuarios nuevos) con la lista de requisitos que se
 * pone en verde mientras se escribe.
 */
class ResetPassword extends BaseResetPassword
{
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            PasswordRequirements::make(),
        ]);
    }

    protected function getPasswordFormComponent(): Component
    {
        /** @var TextInput $field */
        $field = parent::getPasswordFormComponent();

        return $field->live(debounce: 300);
    }

    protected function getPasswordConfirmationFormComponent(): Component
    {
        /** @var TextInput $field */
        $field = parent::getPasswordConfirmationFormComponent();

        return $field->live(debounce: 300);
    }
}
