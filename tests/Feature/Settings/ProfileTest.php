<?php

use App\Filament\Pages\Auth\EditProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

beforeEach(fn () => seedConfiguration());

it('guarda los datos de contacto y la firma del operador', function () {
    Storage::fake(config('compliance.signatures.disk'));
    $operator = userWithRole('Operador');
    actingAs($operator);

    livewire(EditProfile::class)
        ->fillForm([
            'name' => 'ana maría',
            'profile.department' => 'Operaciones',
            'profile.mobile' => '3001234567',
            'profile.signature_path' => UploadedFile::fake()->image('firma.png'),
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $operator->refresh();

    expect($operator->name)->toBe('ANA MARÍA')
        ->and($operator->profile?->department)->toBe('Operaciones')
        ->and($operator->profile?->signature_path)->toStartWith(config('compliance.signatures.directory').'/');

    Storage::disk(config('compliance.signatures.disk'))->assertExists((string) $operator->profile?->signature_path);
});

it('la firma solo la carga quien opera solicitudes', function () {
    actingAs(userWithRole('Standard'));

    livewire(EditProfile::class)->assertFormFieldHidden('profile.signature_path');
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
