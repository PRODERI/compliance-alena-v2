<?php

namespace App\Mail\ServiceRequests;

use App\Enums\Catalog;
use App\Enums\ServiceRequestDocumentKind;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Services\ConceptPdf;
use App\Services\DocumentStorage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Resultado al cliente con el concepto adjunto: el cargado por el Oficial o el generado (v1: NotificationResultMail). */
class ResultIssued extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public ServiceRequest $serviceRequest) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.result.subject', [
            'type' => $this->serviceRequest->type_service,
            'name' => $this->serviceRequest->name_of_the_evaluated,
        ]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.service-requests.result', with: [
            'request' => $this->serviceRequest,
            'result' => CatalogItem::labelFor(Catalog::Results, $this->serviceRequest->result),
            'url' => url('/'),
        ]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $custom = $this->serviceRequest->documents()->where('kind', ServiceRequestDocumentKind::CustomConcept->value)->latest('id')->first();

        if ($custom) {
            $content = app(DocumentStorage::class)->contents($custom);

            return $content === null ? [] : [Attachment::fromData(fn () => $content, 'Concepto_'.$this->serviceRequest->code.'.pdf')->withMime('application/pdf')];
        }

        $pdf = app(ConceptPdf::class);

        return [Attachment::fromData(fn () => $pdf->render($this->serviceRequest), $pdf->fileName($this->serviceRequest))->withMime('application/pdf')];
    }
}
