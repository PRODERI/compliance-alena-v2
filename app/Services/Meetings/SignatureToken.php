<?php

namespace App\Services\Meetings;

use App\Models\MeetingAssistant;
use App\Models\MeetingDocument;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Str;

/**
 * Token del enlace de firma, en el MISMO formato de v1 para que sigan sirviendo los correos ya enviados:
 * base64( encrypt({metting_document_id, assistant_id, timestamp, hash}) . '|' . approve|reject ).
 * Depende del APP_KEY (D7: mismo de v1; APP_PREVIOUS_KEYS si se rota).
 */
class SignatureToken
{
    public const APPROVE = 'approve';

    public const REJECT = 'reject';

    public function make(MeetingDocument $meeting, MeetingAssistant $assistant, string $action): string
    {
        $payload = encrypt([
            'metting_document_id' => $meeting->id,
            'assistant_id' => $assistant->id,
            'timestamp' => now()->timestamp,
            'hash' => Str::random(32),
        ]);

        return base64_encode($payload.'|'.$action);
    }

    /**
     * @return array{meeting_id: int, assistant_id: int, action: string}|null null si es inválido o venció
     */
    public function parse(string $token): ?array
    {
        $decoded = base64_decode($token, true);

        if ($decoded === false || ! str_contains($decoded, '|')) {
            return null;
        }

        [$encrypted, $action] = explode('|', $decoded, 2);

        if (! in_array($action, [self::APPROVE, self::REJECT], true)) {
            return null;
        }

        try {
            $data = decrypt($encrypted);
        } catch (DecryptException) {
            return null;
        }

        if (! is_array($data) || ! isset($data['metting_document_id'], $data['assistant_id'], $data['timestamp'])) {
            return null;
        }

        $maxAge = (int) config('compliance.meetings.signature_link_days') * 86400;

        if (now()->timestamp - (int) $data['timestamp'] > $maxAge) {
            return null;
        }

        return ['meeting_id' => (int) $data['metting_document_id'], 'assistant_id' => (int) $data['assistant_id'], 'action' => $action];
    }
}
