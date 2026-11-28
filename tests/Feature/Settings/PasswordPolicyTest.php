<?php

use App\Filament\Auth\ResetPassword;
use App\Filament\Pages\Auth\EditProfile;
use App\Mail\Users\Welcome;
use App\Support\PasswordPolicy;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Livewire\livewire;

beforeEach(fn () => seedConfiguration());

it('cada requisito se marca cuando se cumple, incluido que las dos coincidan', function () {
    $ok = fn (array $checks) => array_column($checks, 'ok');

    expect($ok(PasswordPolicy::checks('', '')))->toBe([false, false, false, false, false, false])
        ->and($ok(PasswordPolicy::checks('abcdefghij', 'x')))->toBe([true, false, true, false, false, false])
        ->and($ok(PasswordPolicy::checks('Clave#Segura2026', 'Clave#Segura2026')))->toBe([true, true, true, true, true, true]);
});

it('los requisitos se configuran', function () {
    config(['security.password_symbols' => false, 'security.password_mixed_case' => false, 'security.password_min_length' => 12]);

    expect(array_column(PasswordPolicy::checks('clave', 'clave'), 'label'))
        ->toBe([__('ui.password.min', ['count' => 12]), __('ui.password.number'), __('ui.password.match')]);
});

it('en el perfil se ven los tres campos, la actual arriba, y no acepta una contraseña débil', function () {
    $user = userWithRole('Standard');
    $user->update(['password' => Hash::make('Actual#2026x')]);
    actingAs($user);

    livewire(EditProfile::class)
        ->assertFormFieldVisible('currentPassword')
        ->assertFormFieldVisible('password')
        ->assertFormFieldVisible('passwordConfirmation')
        ->assertSee(__('ui.password.title'))
        ->fillForm(['currentPassword' => 'Actual#2026x', 'password' => 'debil123', 'passwordConfirmation' => 'debil123'])
        ->call('save')
        ->assertHasFormErrors(['password']);

    livewire(EditProfile::class)
        ->fillForm(['currentPassword' => 'Actual#2026x', 'password' => 'Nueva#Segura2026', 'passwordConfirmation' => 'Nueva#Segura2026'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Hash::check('Nueva#Segura2026', (string) $user->fresh()?->password))->toBeTrue();
});

it('si no se cambia la contraseña no se exige la actual ni la confirmación', function () {
    actingAs(userWithRole('Standard'));

    livewire(EditProfile::class)->fillForm(['name' => 'ana'])->call('save')->assertHasNoFormErrors();
});

it('el enlace de bienvenida abre "Crea tu contraseña" y el de olvidé la contraseña "Elige tu contraseña nueva"', function () {
    $user = userWithRole('Standard');
    $token = Password::broker()->createToken($user);

    $welcomeUrl = Filament::getPanel('app')->getResetPasswordUrl($token, $user, ['bienvenida' => 1]);
    get($welcomeUrl)->assertOk()->assertSee(__('ui.auth.welcome_heading'))->assertSee(__('ui.auth.welcome_submit'))->assertDontSee(__('ui.auth.reset_heading'));

    get(Filament::getPanel('app')->getResetPasswordUrl($token, $user))->assertOk()->assertSee(__('ui.auth.reset_heading'))->assertDontSee(__('ui.auth.welcome_heading'));

    // La marca va dentro de la firma: agregarla a mano a un enlace de restablecer lo invalida.
    get(Filament::getPanel('app')->getResetPasswordUrl($token, $user).'&bienvenida=1')->assertForbidden();
});

it('el correo de bienvenida lleva el enlace para crear la contraseña', function () {
    $user = userWithRole('Standard');

    expect((new Welcome($user, 'token-de-prueba'))->render())->toContain('bienvenida=1');
});

it('la página de restablecer muestra los requisitos', function () {
    $user = userWithRole('Standard');
    $token = Password::broker()->createToken($user);

    livewire(ResetPassword::class, ['email' => $user->email, 'token' => $token])
        ->assertSee(__('ui.password.title'))
        ->assertSee(__('ui.password.symbol'));
});
