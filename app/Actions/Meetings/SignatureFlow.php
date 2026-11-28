<?php

namespace App\Actions\Meetings;

use App\Enums\MeetingSignatureStatus;
use App\Jobs\SendMeetingSignatureRequest;
use App\Mail\Meetings\SignedMeeting;
use App\Models\MeetingAssistant;
use App\Models\MeetingDocument;
use App\Models\MeetingSignature;
use App\Services\Meetings\SignatureToken;
use App\Support\UserAgent;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Firma de actas (v1: MettingDocumentController): pedir firmas, reenviar a pendientes, registrar la firma
 * desde el enlace del correo y enviar el acta firmada. El estado del acta se recalcula con las respuestas
 * (aprobar o rechazar cuenta como respuesta, como en v1).
 */
class SignatureFlow
{
    public function __construct(private SignatureToken $tokens) {}

    /** @return int asistentes a los que se envió */
    public function requestSignatures(MeetingDocument $meeting, bool $onlyPending = false): int
    {
        $assistants = $meeting->assistants()->get()
            ->when($onlyPending, fn ($all) => $all->filter(fn (MeetingAssistant $a) => $a->signature?->approved !== true));

        foreach ($assistants as $assistant) {
            SendMeetingSignatureRequest::dispatch($meeting, $assistant);
        }

        return $assistants->count();
    }

    /**
     * @return array{meeting: MeetingDocument, assistant: MeetingAssistant, approved: bool}
     */
    public function sign(string $token, ?string $comment, ?string $ip, ?string $userAgent): array
    {
        $data = $this->tokens->parse($token) ?? throw ValidationException::withMessages(['token' => __('meeting.signature.invalid')]);

        $meeting = MeetingDocument::query()->find($data['meeting_id']);
        $signature = MeetingSignature::query()
            ->where('meeting_document_id', $data['meeting_id'])
            ->where('meeting_assistant_id', $data['assistant_id'])
            ->first();

        if (! $meeting || ! $signature) {
            throw ValidationException::withMessages(['token' => __('meeting.signature.invalid')]);
        }

        // Una respuesta registrada no se cambia desde el enlace: si no, un acta completa y enviada podría
        // pasar de aprobada a rechazada (o al revés) con el mismo correo mientras el enlace siga vigente.
        if ($signature->approved !== null) {
            throw ValidationException::withMessages(['token' => __('meeting.signature.already')]);
        }

        $approved = $data['action'] === SignatureToken::APPROVE;

        $signature->update([
            'approved' => $approved,
            'ip_address' => $ip,
            'browser' => UserAgent::browser($userAgent),
            'device' => UserAgent::device($userAgent),
            'approval_date' => now(),
            'comment' => filled($comment) ? trim((string) $comment) : $signature->comment,
        ]);

        $wasComplete = $meeting->signature_status === MeetingSignatureStatus::AllSigned;
        $this->refreshStatus($meeting);

        // La última respuesta completa el acta: se envía firmada a todos sin esperar el botón.
        if (! $wasComplete && $meeting->signature_status === MeetingSignatureStatus::AllSigned && config('compliance.meetings.auto_send_signed')) {
            $this->sendSigned($meeting);
        }

        return ['meeting' => $meeting, 'assistant' => $signature->assistant, 'approved' => $approved];
    }

    public function sendSigned(MeetingDocument $meeting): int
    {
        if ($meeting->signature_status !== MeetingSignatureStatus::AllSigned) {
            throw ValidationException::withMessages(['status' => 'El acta todavía no tiene todas las firmas.']);
        }

        $assistants = $meeting->assistants()->get();

        foreach ($assistants as $assistant) {
            Mail::to($assistant->email)->queue(new SignedMeeting($meeting, $assistant));
        }

        return $assistants->count();
    }

    public function refreshStatus(MeetingDocument $meeting): void
    {
        $total = $meeting->signatures()->count();
        $answered = $meeting->signatures()->whereNotNull('approved')->count();

        $meeting->update(['signature_status' => match (true) {
            $answered === 0 => MeetingSignatureStatus::NoneSigned,
            $answered < $total => MeetingSignatureStatus::PartiallySigned,
            default => MeetingSignatureStatus::AllSigned,
        }]);
    }

    public function token(MeetingDocument $meeting, MeetingAssistant $assistant, string $action): string
    {
        return $this->tokens->make($meeting, $assistant, $action);
    }
}
