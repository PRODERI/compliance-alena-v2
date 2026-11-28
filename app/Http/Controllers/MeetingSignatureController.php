<?php

namespace App\Http\Controllers;

use App\Actions\Meetings\SignatureFlow;
use App\Enums\Catalog;
use App\Models\CatalogItem;
use App\Models\MeetingDocument;
use App\Models\MeetingSignature;
use App\Services\Meetings\MeetingPdf;
use App\Services\Meetings\SignatureToken;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Firma pública de actas desde el enlace del correo (v1: processSignatureFromEmail). Misma ruta y mismo
 * token que v1. A diferencia de v1, abrir el enlace no firma: muestra el resumen del acta y la confirmación,
 * y la firma se registra al confirmar (POST), así los antivirus de correo que abren enlaces no firman por la
 * persona. Con el mismo token se puede ver el acta completa en PDF.
 */
class MeetingSignatureController
{
    public function show(string $token, SignatureToken $tokens): View
    {
        [$meeting, $signature, $data] = $this->resolve($token, $tokens);

        return $this->page($meeting, $signature, $token, [
            'approve' => $signature->approved !== null ? (bool) $signature->approved : $data['action'] === SignatureToken::APPROVE,
            'done' => $signature->approved !== null,
            'already' => $signature->approved !== null
                ? (filled($signature->approval_date) ? Carbon::parse($signature->approval_date)->timezone(config('compliance.display_timezone'))->format('d/m/Y h:i A') : '—')
                : null,
        ]);
    }

    public function store(Request $request, string $token, SignatureFlow $flow, SignatureToken $tokens): View
    {
        $request->validate(['comment' => ['nullable', 'string', 'min:20', 'max:2000']]);

        try {
            $result = $flow->sign($token, $request->input('comment'), $request->ip(), $request->userAgent());
        } catch (ValidationException $e) {
            abort(403, (string) collect($e->errors())->flatten()->first());
        }

        [$meeting, $signature] = $this->resolve($token, $tokens);

        return $this->page($meeting, $signature, $token, ['approve' => $result['approved'], 'done' => true, 'already' => null]);
    }

    /** El acta completa (borrador, sin firmas) para leerla antes de firmar, con el mismo enlace del correo. */
    public function pdf(string $token, SignatureToken $tokens, MeetingPdf $pdf): Response
    {
        [$meeting] = $this->resolve($token, $tokens);

        return response($pdf->render($meeting, withSignatures: false), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf->fileName($meeting).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array{0: MeetingDocument, 1: MeetingSignature, 2: array{meeting_id: int, assistant_id: int, action: string}} */
    private function resolve(string $token, SignatureToken $tokens): array
    {
        $data = $tokens->parse($token) ?? abort(403, __('meeting.signature.invalid'));
        $meeting = MeetingDocument::query()->with(['company', 'user', 'assistants'])->find($data['meeting_id']);
        abort_if($meeting === null, 403, __('meeting.signature.invalid'));

        $signature = MeetingSignature::query()->with('assistant')->where('meeting_document_id', $meeting->id)
            ->where('meeting_assistant_id', $data['assistant_id'])->first();
        abort_if($signature === null, 403, __('meeting.signature.invalid'));

        return [$meeting, $signature, $data];
    }

    /** @param  array{approve: bool, done: bool, already: ?string}  $state */
    private function page(MeetingDocument $meeting, MeetingSignature $signature, string $token, array $state): View
    {
        $excerpt = fn (?string $text) => Str::limit(trim((string) preg_replace('/\s+/', ' ', (string) $text)), 400);

        return view('meetings.signature', [
            ...$state,
            'meeting' => $meeting,
            'assistant' => $signature->assistant,
            'role' => $signature->type,
            'brand' => MeetingPdf::brand($meeting),
            'colors' => config('branding.colors'),
            'token' => $token,
            'modality' => CatalogItem::labelFor(Catalog::MeetingModalities, $meeting->modality) ?? '—',
            'objective' => $excerpt($meeting->objective),
            'conclusions' => $excerpt($meeting->conclusions_and_commitments),
        ]);
    }
}
