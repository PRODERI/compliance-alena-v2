<?php

namespace App\Filament\Auth;

use App\Filament\Support\PasswordRequirements;
use Filament\Actions\Action;
use Filament\Auth\Pages\PasswordReset\ResetPassword as BaseResetPassword;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;
use SensitiveParameter;

/**
 * Elegir contraseña, con la lista de requisitos que se pone en verde mientras se escribe. La usa el enlace de
 * "¿Olvidaste tu contraseña?" y también el de bienvenida a un usuario nuevo: ese llega con ?bienvenida=1 (dentro de la
 * firma del enlace, App\Mail\Users\Welcome) y la página dice "Crea tu contraseña" en lugar de restablecerla.
 */
class ResetPassword extends BaseResetPassword
{
    #[Locked]
    public bool $welcome = false;

    public function mount(?string $email = null, #[SensitiveParameter] ?string $token = null): void
    {
        parent::mount($email, $token);

        $this->welcome = request()->boolean('bienvenida');
    }

    public function getTitle(): string|Htmlable
    {
        return $this->welcome ? __('ui.auth.welcome_heading') : __('ui.auth.reset_heading');
    }

    public function getHeading(): string|Htmlable|null
    {
        return $this->getTitle();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            PasswordRequirements::make(),
        ]);
    }

    public function getResetPasswordFormAction(): Action
    {
        return parent::getResetPasswordFormAction()
            ->label($this->welcome ? __('ui.auth.welcome_submit') : __('ui.auth.reset_submit'));
    }

    protected function getEmailFormComponent(): Component
    {
        /** @var TextInput $field */
        $field = parent::getEmailFormComponent();

        return $field->label(__('ui.auth.email'));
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
