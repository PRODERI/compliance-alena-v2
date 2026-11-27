<?php

namespace App\Mail\Meetings;

use App\Models\MeetingAssistant;
use App\Models\MeetingDocument;
use App\Services\Meetings\MeetingPdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Acta firmada a cada asistente (v1: SignedMettingDocumentPDF). */
class SignedMeeting extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public MeetingDocument $meeting, public MeetingAssistant $assistant) {}

    public function envelope(): Envelope
    {
        $brand = MeetingPdf::brand($this->meeting);

        return new Envelope(
            from: new Address($brand['from_address'], $brand['from_name']),
            subject: __('meeting.mail.signed_subject', ['name' => $this->meeting->name]),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.meetings.signed', with: ['meeting' => $this->meeting, 'assistant' => $this->assistant, 'brand' => MeetingPdf::brand($this->meeting)]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $pdf = app(MeetingPdf::class);

        return [Attachment::fromData(fn () => $pdf->render($this->meeting, withSignatures: true), $pdf->fileName($this->meeting))->withMime('application/pdf')];
    }
}
