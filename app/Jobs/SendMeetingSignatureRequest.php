<?php

namespace App\Jobs;

use App\Mail\Meetings\SignatureRequest;
use App\Models\MeetingAssistant;
use App\Models\MeetingDocument;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/** Envía a un asistente la solicitud de firma con el borrador en PDF (v1: SendMettingDocumentSignatureEmail). */
class SendMeetingSignatureRequest implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public MeetingDocument $meeting, public MeetingAssistant $assistant) {}

    public function handle(): void
    {
        Mail::to($this->assistant->email)->send(new SignatureRequest($this->meeting, $this->assistant));
    }
}
