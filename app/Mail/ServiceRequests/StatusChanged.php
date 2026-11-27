<?php

namespace App\Mail\ServiceRequests;

use App\Enums\ServiceRequestStatus;
use App\Models\ServiceRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Cambio de estado al cliente (v1: NotificationStatusProcessMail y NotificationRejected). En una
 * intensificación incluye el motivo y los documentos pedidos.
 */
class StatusChanged extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public ServiceRequest $serviceRequest) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.status_changed.subject', [
            'status' => $this->serviceRequest->status->getLabel(),
            'name' => $this->serviceRequest->name_of_the_evaluated,
        ]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.service-requests.status-changed', with: [
            'request' => $this->serviceRequest,
            'rejected' => $this->serviceRequest->status === ServiceRequestStatus::Rejected,
            'intensified' => $this->serviceRequest->status === ServiceRequestStatus::Intensified,
            'comment' => trim(strip_tags((string) $this->serviceRequest->operador_to_customer_comment)),
            'url' => url('/'),
        ]);
    }
}
