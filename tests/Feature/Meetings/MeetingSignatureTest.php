<?php

use App\Actions\Meetings\SignatureFlow;
use App\Enums\MeetingSignatureStatus;
use App\Jobs\SendMeetingSignatureRequest;
use App\Mail\Meetings\SignatureRequest;
use App\Mail\Meetings\SignedMeeting;
use App\Models\MeetingAssistant;
use App\Models\MeetingDocument;
use App\Services\Meetings\MeetingPdf;
use App\Services\Meetings\SignatureToken;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;

beforeEach(fn () => seedConfiguration());

/** Acta con dos asistentes sin firmar. */
function meetingWithAssistants(): MeetingDocument
{
    $meeting = MeetingDocument::factory()->create();
    $meeting->assistants()->attach(MeetingAssistant::factory()->count(2)->create(), ['type' => 'Participante']);

    return $meeting;
}

/** Token construido exactamente como lo hacía v1 (SendMettingDocumentSignatureEmail + MettingDocumentSignatureRequest). */
function v1Token(MeetingDocument $meeting, MeetingAssistant $assistant, string $action): string
{
    $signatureToken = encrypt([
        'metting_document_id' => $meeting->id,
        'assistant_id' => $assistant->id,
        'timestamp' => now()->timestamp,
        'hash' => Str::random(32),
    ]);

    return base64_encode($signatureToken.'|'.$action);
}

describe('tokens', function () {
    it('acepta los tokens con el formato de v1', function () {
        $meeting = meetingWithAssistants();
        $assistant = $meeting->assistants->first();

        expect(app(SignatureToken::class)->parse(v1Token($meeting, $assistant, 'approve')))
            ->toBe(['meeting_id' => $meeting->id, 'assistant_id' => $assistant->id, 'action' => 'approve']);
    });

    it('rechaza tokens vencidos, alterados o con otra acción', function () {
        $meeting = meetingWithAssistants();
        $assistant = $meeting->assistants->first();
        $tokens = app(SignatureToken::class);
        $token = v1Token($meeting, $assistant, 'approve');

        expect($tokens->parse(base64_encode('basura|approve')))->toBeNull()
            ->and($tokens->parse(base64_encode(base64_decode($token).'x')))->toBeNull()
            ->and($tokens->parse(v1Token($meeting, $assistant, 'firmar-todo')))->toBeNull();

        travel(config('compliance.meetings.signature_link_days') + 1)->days();
        expect($tokens->parse($token))->toBeNull();
    });
});

describe('firma pública', function () {
    it('abrir el enlace no firma: muestra una confirmación', function () {
        $meeting = meetingWithAssistants();
        $token = v1Token($meeting, $meeting->assistants->first(), 'approve');

        get("/metting-documents/signature/process/{$token}")->assertOk()->assertSee('Confirmar aprobación');

        expect($meeting->signatures()->whereNotNull('approved')->count())->toBe(0);
    });

    it('al confirmar registra la firma, el comentario y actualiza el estado del acta', function () {
        $meeting = meetingWithAssistants();
        [$first, $second] = $meeting->assistants->all();

        post('/metting-documents/signature/process/'.v1Token($meeting, $first, 'approve'), ['comment' => 'Estoy de acuerdo con los compromisos.'], ['User-Agent' => 'Mozilla/5.0 (iPhone) Safari/604.1'])
            ->assertOk()->assertSee('Acta de reunión aprobada');

        $signature = $meeting->signatures()->where('meeting_assistant_id', $first->id)->sole();
        expect($signature->approved)->toBeTrue()
            ->and($signature->comment)->toBe('Estoy de acuerdo con los compromisos.')
            ->and($signature->device)->toBe('Celular')
            ->and($signature->ip_address)->not->toBeNull()
            ->and($meeting->fresh()?->signature_status)->toBe(MeetingSignatureStatus::PartiallySigned);

        post('/metting-documents/signature/process/'.v1Token($meeting, $second, 'reject'))->assertSee('Acta de reunión rechazada');

        expect($meeting->fresh()?->signature_status)->toBe(MeetingSignatureStatus::AllSigned);
    });

    it('la página de firma muestra a quién firma, el resumen del acta y el enlace al PDF completo', function () {
        $meeting = meetingWithAssistants();
        $meeting->update(['objective' => 'Revisar los compromisos del trimestre']);
        $first = $meeting->assistants->first();
        $token = v1Token($meeting, $first, 'approve');

        get("/metting-documents/signature/process/{$token}")->assertOk()
            ->assertSee(__('meeting.signature.greeting', ['name' => $first->fullname]))
            ->assertSee(__('meeting.signature.summary'))
            ->assertSee('Revisar los compromisos del trimestre')
            ->assertSee($meeting->company->name)
            ->assertSee(route('meetings.signature.pdf', ['token' => $token]), false);

        get(route('meetings.signature.pdf', ['token' => $token]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        get(route('meetings.signature.pdf', ['token' => base64_encode('nada|approve')]))->assertForbidden();
        expect($meeting->signatures()->whereNotNull('approved')->count())->toBe(0);
    });

    it('al responder el último asistente, el acta firmada se envía sola a todos', function () {
        Mail::fake();
        $meeting = meetingWithAssistants();
        [$first, $second] = $meeting->assistants->all();

        post('/metting-documents/signature/process/'.v1Token($meeting, $first, 'approve'))->assertOk();
        Mail::assertNotQueued(SignedMeeting::class);

        post('/metting-documents/signature/process/'.v1Token($meeting, $second, 'approve'))->assertOk();
        Mail::assertQueued(SignedMeeting::class, 2);
        Mail::assertQueued(SignedMeeting::class, fn (SignedMeeting $mail) => $mail->hasTo($first->email));
    });

    it('el envío automático se puede apagar y el botón sigue sirviendo para reenviar', function () {
        Mail::fake();
        config(['compliance.meetings.auto_send_signed' => false]);
        $meeting = meetingWithAssistants();

        foreach ($meeting->assistants as $assistant) {
            post('/metting-documents/signature/process/'.v1Token($meeting, $assistant, 'approve'))->assertOk();
        }
        Mail::assertNotQueued(SignedMeeting::class);

        expect(app(SignatureFlow::class)->sendSigned($meeting->fresh()))->toBe(2);
        Mail::assertQueued(SignedMeeting::class, 2);
    });

    it('una firma registrada no se puede cambiar desde el enlace', function () {
        $meeting = meetingWithAssistants();
        $first = $meeting->assistants->first();

        post('/metting-documents/signature/process/'.v1Token($meeting, $first, 'approve'))->assertOk();

        // Volver a abrir cualquiera de los dos enlaces muestra la respuesta ya registrada, sin formulario.
        get('/metting-documents/signature/process/'.v1Token($meeting, $first, 'reject'))
            ->assertOk()->assertSee('Acta de reunión aprobada')->assertDontSee('Confirmar rechazo');

        // Y el envío directo se rechaza: la firma sigue aprobada.
        post('/metting-documents/signature/process/'.v1Token($meeting, $first, 'reject'))
            ->assertForbidden();
        expect($meeting->signatures()->where('meeting_assistant_id', $first->id)->value('approved'))->toBeTrue();
    });

    it('un token inválido o de un asistente que no está en el acta da 403', function () {
        $meeting = meetingWithAssistants();
        $outsider = MeetingAssistant::factory()->create();

        get('/metting-documents/signature/process/'.base64_encode('nada|approve'))->assertForbidden();
        post('/metting-documents/signature/process/'.v1Token($meeting, $outsider, 'approve'))->assertForbidden();
    });

    it('el comentario, si se escribe, tiene al menos 20 caracteres (como v1)', function () {
        $meeting = meetingWithAssistants();

        post('/metting-documents/signature/process/'.v1Token($meeting, $meeting->assistants->first(), 'approve'), ['comment' => 'corto'])
            ->assertSessionHasErrors('comment');
    });
});

describe('envíos', function () {
    it('pide firmas a todos o solo a los que no han aprobado', function () {
        Queue::fake();
        $meeting = meetingWithAssistants();
        $flow = app(SignatureFlow::class);
        $flow->sign($flow->token($meeting, $meeting->assistants->first(), 'approve'), null, '10.0.0.1', 'test');

        expect($flow->requestSignatures($meeting))->toBe(2)
            ->and($flow->requestSignatures($meeting->fresh(), onlyPending: true))->toBe(1);
        Queue::assertPushed(SendMeetingSignatureRequest::class, 3);
    });

    it('la solicitud lleva el borrador, los enlaces y el remitente de la marca', function () {
        $owner = userWithRole('acoficum');
        $meeting = MeetingDocument::factory()->for($owner)->create();
        $assistant = MeetingAssistant::factory()->create();
        $meeting->assistants()->attach($assistant, ['type' => 'Participante']);
        config(['mail-branding.acoficum.from_address' => 'actas@acoficum.test']);

        $mail = new SignatureRequest($meeting, $assistant);
        $html = $mail->render();

        expect($mail->envelope()->from?->address)->toBe('actas@acoficum.test')
            ->and($html)->toContain('/metting-documents/signature/process/')
            ->and($html)->toContain(__('meeting.mail.summary'), __('meeting.mail.your_role'), 'Participante', __('meeting.mail.full_pdf'))
            ->and($mail->attachments())->toHaveCount(1);
    });

    it('el acta firmada solo se envía con todas las firmas', function () {
        Mail::fake();
        $meeting = meetingWithAssistants();
        $flow = app(SignatureFlow::class);

        expect(fn () => $flow->sendSigned($meeting))->toThrow(ValidationException::class);

        foreach ($meeting->assistants as $assistant) {
            $flow->sign($flow->token($meeting, $assistant, 'approve'), null, null, null);
        }

        // Se envió sola al responder el último; el botón la reenvía.
        Mail::assertQueued(SignedMeeting::class, 2);
        expect($flow->sendSigned($meeting->fresh()))->toBe(2);
        Mail::assertQueued(SignedMeeting::class, 4);
    });

    it('genera el PDF del acta con y sin firmas', function () {
        $meeting = meetingWithAssistants();

        expect(app(MeetingPdf::class)->render($meeting, withSignatures: true))->toStartWith('%PDF')
            ->and(app(MeetingPdf::class)->render($meeting, withSignatures: false))->toStartWith('%PDF');
    });
});
