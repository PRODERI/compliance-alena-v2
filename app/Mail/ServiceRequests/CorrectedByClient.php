<?php

namespace App\Mail\ServiceRequests;

use App\Models\ServiceRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Aviso al operador que rechazó la solicitud: el cliente ya la corrigió y volvió a su bandeja En proceso. */
class CorrectedByClient extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public ServiceRequest $serviceRequest) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.corrected.subject', ['name' => $this->serviceRequest->name_of_the_evaluated]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.service-requests.corrected-by-client', with: [
            'request' => $this->serviceRequest,
            'url' => url('operacion/en-proceso'),
        ]);
    }
}
