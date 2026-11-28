<?php

use App\Filament\Auth\RequestPasswordReset;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifications;
use Livewire\Livewire;

beforeEach(fn () => seedConfiguration());

it('responde igual exista o no la cuenta, y en español', function () {
    Notifications::fake();
    $user = User::factory()->create();

    Livewire::test(RequestPasswordReset::class)
        ->fillForm(['email' => $user->email])->call('request');
    Notification::assertNotified(__('passwords.sent'));

    Livewire::test(RequestPasswordReset::class)
        ->fillForm(['email' => 'nadie@example.test'])->call('request');
    Notification::assertNotified(__('passwords.sent'));

    expect(__('passwords.user'))->toBe(__('passwords.sent'));
});

it('los mensajes del framework están traducidos', function (string $key) {
    expect(__($key))->not->toBe($key);
})->with(['auth.failed', 'auth.throttle', 'passwords.token', 'passwords.reset', 'validation.required', 'validation.max.string', 'pagination.next']);
