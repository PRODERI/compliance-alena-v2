<?php

namespace App\Mail\Meetings;

use App\Enums\Catalog;
use App\Models\CatalogItem;
use App\Models\MeetingAssistant;
use App\Models\MeetingDocument;
use App\Services\Meetings\MeetingPdf;
use App\Services\Meetings\SignatureToken;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/** Solicitud de firma con enlaces aprobar/rechazar y el borrador del acta (v1: MettingDocumentSignatureRequest). */
class SignatureRequest extends Mailable
{
    public function __construct(public MeetingDocument $meeting, public MeetingAssistant $assistant) {}

    public function envelope(): Envelope
    {
        $brand = MeetingPdf::brand($this->meeting);

        return new Envelope(
            from: new Address($brand['from_address'], $brand['from_name']),
            subject: __('meeting.mail.request_subject', ['name' => $this->meeting->name]),
        );
    }

    public function content(): Content
    {
        $tokens = app(SignatureToken::class);
        $this->meeting->loadMissing(['company', 'user', 'assistants']);
        $excerpt = fn (?string $text) => Str::limit(trim((string) preg_replace('/\s+/', ' ', (string) $text)), 280);

        return new Content(markdown: 'mail.meetings.signature-request', with: [
            'meeting' => $this->meeting,
            'assistant' => $this->assistant,
            'brand' => MeetingPdf::brand($this->meeting),
            'approveUrl' => route('meetings.signature', ['token' => $tokens->make($this->meeting, $this->assistant, SignatureToken::APPROVE)]),
            'rejectUrl' => route('meetings.signature', ['token' => $tokens->make($this->meeting, $this->assistant, SignatureToken::REJECT)]),
            'days' => (int) config('compliance.meetings.signature_link_days'),
            'modality' => CatalogItem::labelFor(Catalog::MeetingModalities, $this->meeting->modality) ?? '—',
            'role' => $this->meeting->assistants->firstWhere('id', $this->assistant->id)->signature->type ?? '—',
            'participants' => $this->meeting->assistants->count(),
            'objective' => $excerpt($this->meeting->objective) ?: '—',
            'conclusions' => $excerpt($this->meeting->conclusions_and_commitments),
        ]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $pdf = app(MeetingPdf::class);

        return [Attachment::fromData(fn () => $pdf->render($this->meeting, withSignatures: false), $pdf->fileName($this->meeting))->withMime('application/pdf')];
    }
}
