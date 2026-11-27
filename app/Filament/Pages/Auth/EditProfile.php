<?php

namespace App\Filament\Pages\Auth;

use App\Enums\Permission;
use App\Models\User;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Perfil propio (v1: User\ProfileController), ordenado en bloques: datos personales, contacto y firma,
 * y contraseña. El correo es el usuario para entrar: lo ve, pero solo lo cambia quien administra usuarios.
 */
class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema->inlineLabel(false)->components([
            Section::make(__('ui.profile.personal'))->description(__('ui.profile.personal_help'))
                ->icon(Heroicon::OutlinedUserCircle)->aside()->columns(2)->schema([
                    $this->getNameFormComponent()
                        ->dehydrateStateUsing(fn (string $state) => mb_strtoupper(trim($state))),
                    TextInput::make('lastname')->label('Apellido')->required()->maxLength(100)
                        ->dehydrateStateUsing(fn (string $state) => mb_strtoupper(trim($state))),
                    TextInput::make('email')->label(__('ui.profile.email'))->email()->columnSpanFull()
                        ->disabled()->dehydrated(false)
                        ->prefixIcon(Heroicon::OutlinedLockClosed)
                        ->helperText(__('ui.profile.email_help')),
                ]),
            Section::make(__('ui.profile.contact'))->description(__('ui.profile.contact_help'))
                ->icon(Heroicon::OutlinedPhone)->aside()->columns(2)->relationship('profile')->schema([
                    TextInput::make('department')->label('Área')->maxLength(100),
                    TextInput::make('workstation')->label('Cargo')->maxLength(100),
                    TextInput::make('mobile')->label('Teléfono celular')->tel()
                        ->regex(config('compliance.mobile_pattern'))
                        ->validationMessages(['regex' => 'Escriba un celular de 10 dígitos, con indicativo opcional.']),
                    FileUpload::make('signature_path')->label('Firma')->columnSpanFull()
                        ->helperText('Imagen de su firma para el concepto en PDF. PNG o JPG, máximo 2 MB.')
                        ->image()->acceptedFileTypes(['image/png', 'image/jpeg'])->maxSize(2048)
                        ->disk(config('compliance.signatures.disk'))
                        ->directory(config('compliance.signatures.directory'))
                        ->visible(fn () => $this->user()->checkPermissionTo(Permission::OperatorService->value)),
                ]),
            Section::make(__('ui.profile.password'))->description(__('ui.profile.password_help'))
                ->icon(Heroicon::OutlinedKey)->aside()->columns(2)->schema([
                    $this->getPasswordFormComponent(),
                    $this->getPasswordConfirmationFormComponent(),
                    $this->getCurrentPasswordFormComponent()->columnSpanFull(),
                ]),
        ]);
    }

    /** La verificación en dos pasos con el mismo formato de bloque que el resto del perfil. */
    public function getMultiFactorAuthenticationContentComponent(): ?Component
    {
        $component = parent::getMultiFactorAuthenticationContentComponent();

        if (! $component instanceof Section) {
            return $component;
        }

        return Section::make(__('ui.profile.mfa'))->description(__('ui.profile.mfa_help'))
            ->icon(Heroicon::OutlinedShieldCheck)->aside()
            ->schema($component->getDefaultChildComponents());
    }

    /** El correo no se cambia desde aquí, aunque alguien quite el bloqueo del campo en el navegador. */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        unset($data['email']);

        return $data;
    }

    private function user(): User
    {
        /** @var User */
        return $this->getUser();
    }
}
