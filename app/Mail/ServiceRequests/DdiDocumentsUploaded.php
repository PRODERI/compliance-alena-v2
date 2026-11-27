<?php

namespace App\Mail\ServiceRequests;

use App\Models\ServiceRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** El cliente adjuntó los documentos DDI que pidió el operador (v1: NotificationDdiDocumentsMail). */
class DdiDocumentsUploaded extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public ServiceRequest $serviceRequest) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.ddi_uploaded.subject', ['name' => $this->serviceRequest->name_of_the_evaluated]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.service-requests.ddi-documents-uploaded', with: [
            'request' => $this->serviceRequest,
            'url' => url('/'),
        ]);
    }
}
