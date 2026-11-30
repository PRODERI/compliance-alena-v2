<?php

use App\Filament\Pages\Auth\EditProfile;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

beforeEach(fn () => seedConfiguration());

it('guarda los datos de contacto del operador', function () {
    $operator = userWithRole('Operador');
    actingAs($operator);

    livewire(EditProfile::class)
        ->fillForm([
            'name' => 'ana maría',
            'profile.department' => 'Operaciones',
            'profile.workstation' => 'Analista',
            'profile.mobile' => '3001234567',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $operator->refresh();

    expect($operator->name)->toBe('ANA MARÍA')
        ->and($operator->profile?->department)->toBe('Operaciones')
        ->and($operator->profile?->workstation)->toBe('Analista');
});

it('el perfil ya no pide una imagen de firma', function () {
    actingAs(userWithRole('Operador'));

    livewire(EditProfile::class)->assertFormFieldDoesNotExist('profile.signature_path');
});

it('ofrece la verificación en dos pasos con app', function () {
    actingAs(userWithRole('Standard'))
        ->get('/profile')
        ->assertOk()
        ->assertSee('autenticación', false);
});

it('el usuario ve su correo pero no lo puede cambiar', function () {
    $user = userWithRole('Standard');
    $email = $user->email;
    actingAs($user);

    livewire(EditProfile::class)
        ->assertFormFieldDisabled('email')
        ->set('data.email', 'otro@ejemplo.test')
        ->set('data.currentPassword', 'password')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($user->fresh()?->email)->toBe($email);
});
