<?php

namespace App\Filament\Pages\Auth;

use App\Enums\Permission;
use App\Models\User;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Perfil propio (v1: User\ProfileController). Además de nombre, correo y contraseña, el área, el cargo, el
 * celular y la imagen de firma que se imprime en el concepto PDF (solo para quien opera solicitudes).
 */
class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getNameFormComponent()
                ->dehydrateStateUsing(fn (string $state) => mb_strtoupper(trim($state))),
            TextInput::make('lastname')->label('Apellido')->required()->maxLength(100)
                ->dehydrateStateUsing(fn (string $state) => mb_strtoupper(trim($state))),
            $this->getEmailFormComponent(),
            Section::make('Datos de contacto')->columnSpanFull()->relationship('profile')->schema([
                TextInput::make('department')->label('Área')->maxLength(100),
                TextInput::make('workstation')->label('Cargo')->maxLength(100),
                TextInput::make('mobile')->label('Teléfono')->tel()
                    ->regex(config('compliance.mobile_pattern'))
                    ->validationMessages(['regex' => 'Escriba un celular de 10 dígitos, con indicativo opcional.']),
                FileUpload::make('signature_path')->label('Firma')
                    ->helperText('Imagen de su firma para el concepto en PDF. PNG o JPG, máximo 2 MB.')
                    ->image()->acceptedFileTypes(['image/png', 'image/jpeg'])->maxSize(2048)
                    ->disk(config('compliance.signatures.disk'))
                    ->directory(config('compliance.signatures.directory'))
                    ->visible(fn () => $this->user()->checkPermissionTo(Permission::OperatorService->value)),
            ]),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            $this->getCurrentPasswordFormComponent(),
        ]);
    }

    private function user(): User
    {
        /** @var User */
        return $this->getUser();
    }
}
