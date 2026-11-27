<?php

namespace App\Mail\ServiceRequests;

use App\Models\ServiceRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Aviso de nueva solicitud a quienes tienen el permiso service.notify.new (v1: NotificationNewMail a Operadores). */
class Created extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public ServiceRequest $serviceRequest) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.request_created.subject', [
            'type' => $this->serviceRequest->type_service,
            'name' => $this->serviceRequest->name_of_the_evaluated,
        ]));
    }

    public function content(): Content
    {
        $request = $this->serviceRequest->loadMissing('user.company');

        return new Content(markdown: 'mail.service-requests.created', with: [
            'request' => $request,
            'company' => $request->user->company?->name,
            'url' => url('/'),
        ]);
    }
}
