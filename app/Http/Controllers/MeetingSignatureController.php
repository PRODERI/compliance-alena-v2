<?php

namespace App\Http\Controllers;

use App\Actions\Meetings\SignatureFlow;
use App\Models\MeetingDocument;
use App\Services\Meetings\MeetingPdf;
use App\Services\Meetings\SignatureToken;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Firma pública de actas desde el enlace del correo (v1: processSignatureFromEmail). Misma ruta y mismo
 * token que v1. A diferencia de v1, abrir el enlace no firma: muestra una confirmación y la firma se
 * registra al confirmar (POST), así los antivirus de correo que abren enlaces no firman por la persona.
 */
class MeetingSignatureController
{
    public function show(string $token, SignatureToken $tokens): View
    {
        $data = $tokens->parse($token);
        $meeting = $data ? MeetingDocument::query()->find($data['meeting_id']) : null;

        abort_if($meeting === null, 403, __('meeting.signature.invalid'));

        return view('meetings.signature', [
            'meeting' => $meeting,
            'brand' => MeetingPdf::brand($meeting),
            'approve' => $data['action'] === SignatureToken::APPROVE,
            'token' => $token,
            'done' => false,
        ]);
    }

    public function store(Request $request, string $token, SignatureFlow $flow): View
    {
        $request->validate(['comment' => ['nullable', 'string', 'min:20', 'max:2000']]);

        try {
            $result = $flow->sign($token, $request->input('comment'), $request->ip(), $request->userAgent());
        } catch (ValidationException) {
            abort(403, __('meeting.signature.invalid'));
        }

        return view('meetings.signature', [
            'meeting' => $result['meeting'],
            'brand' => MeetingPdf::brand($result['meeting']),
            'approve' => $result['approved'],
            'token' => $token,
            'done' => true,
        ]);
    }
}
