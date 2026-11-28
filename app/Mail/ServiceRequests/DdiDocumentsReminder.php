<?php

namespace App\Mail\ServiceRequests;

use App\Filament\Resources\ServiceRequests\ServiceRequestResource;
use App\Models\ServiceRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Recuerda al cliente que la Debida Diligencia Intensificada no sigue hasta que cargue los documentos pedidos. */
class DdiDocumentsReminder extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public ServiceRequest $serviceRequest) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.ddi_reminder.subject', ['name' => $this->serviceRequest->name_of_the_evaluated]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.service-requests.ddi-reminder', with: [
            'request' => $this->serviceRequest,
            'url' => ServiceRequestResource::getUrl('index', ['tab' => 'intensified']),
        ]);
    }
}
