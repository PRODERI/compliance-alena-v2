<?php

namespace App\Mail\Users;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Bienvenida con enlace para crear la contraseña (v1 enviaba la contraseña en texto plano). */
class Welcome extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public User $user, #[\SensitiveParameter] public string $token) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.welcome.subject', ['app' => config('app.name')]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.users.welcome', with: [
            'name' => $this->user->fullName(),
            'email' => $this->user->email,
            // ?bienvenida=1 va dentro de la firma: la página dice "Crea tu contraseña" (App\Filament\Auth\ResetPassword).
            'url' => Filament::getPanel('app')->getResetPasswordUrl($this->token, $this->user, ['bienvenida' => 1]),
            'loginUrl' => Filament::getPanel('app')->getLoginUrl(),
            'hours' => intdiv((int) config('auth.passwords.users.expire'), 60),
        ]);
    }
}
