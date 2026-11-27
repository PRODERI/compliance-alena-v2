<?php

namespace App\Mail\Support;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Correo genérico del módulo de soporte. Recibe solo texto ya preparado (nunca modelos ni HTML),
 * así lo que llega al correo es exactamente lo que el servicio decidió mostrar; la vista escapa todo.
 */
class TicketMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 60];

    /**
     * @param  string  $subjectLine  Solo el código del ticket y una frase fija: nunca texto libre del usuario.
     * @param  array<int, string>  $lines  Párrafos del cuerpo.
     * @param  string|null  $quote  Cita corta del mensaje del cliente o del equipo (ya recortada).
     */
    public function __construct(
        public string $subjectLine,
        public string $heading,
        public array $lines,
        public string $actionLabel,
        public string $actionUrl,
        public ?string $quote = null,
    ) {}

    public function envelope(): Envelope
    {
        // Sin saltos de línea: evita inyectar cabeceras si algún texto llegara con ellos.
        return new Envelope(subject: trim((string) preg_replace('/[\r\n]+/', ' ', $this->subjectLine)));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.support.ticket');
    }
}
