<?php

use App\Actions\Meetings\SaveMeeting;
use App\Actions\Meetings\SignatureFlow;
use App\Enums\MeetingSignatureStatus;
use App\Filament\Resources\MeetingDocuments\Pages\CreateMeetingDocument;
use App\Filament\Resources\MeetingDocuments\Pages\ListMeetingDocuments;
use App\Models\Company;
use App\Models\MeetingAssistant;
use App\Models\MeetingDocument;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

beforeEach(fn () => seedConfiguration());

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function meetingData(array $overrides = []): array
{
    return [
        'name' => 'Comité de cumplimiento',
        'company_id' => Company::factory()->create()->id,
        'date' => now()->toDateString(),
        'date_start' => '09:00',
        'date_end' => '10:00',
        'modality' => 'virtual',
        'objective' => 'Revisar alertas',
        'work_schedule' => 'Agenda',
        'performed_activities' => 'Actividades',
        'conclusions_and_commitments' => 'Compromisos',
        'assistants' => [
            ['fullname' => 'Ana Pérez', 'position' => 'Oficial', 'email' => 'ana@example.test', 'type' => 'Organizador'],
            ['fullname' => 'Luis Gómez', 'position' => 'Gerente', 'email' => 'luis@example.test', 'type' => 'Participante'],
        ],
        ...$overrides,
    ];
}

it('crea el acta con código, asistentes y evidencias', function () {
    $user = userWithRole('Empleados');

    $meeting = app(SaveMeeting::class)->handle($user, meetingData(['evidences' => ['metting-documents/x/evidences/foto.jpg']]));

    expect($meeting->code)->toStartWith('AR')
        ->and($meeting->user_id)->toBe($user->id)
        ->and($meeting->signature_status)->toBe(MeetingSignatureStatus::NoneSigned)
        ->and($meeting->assistants()->count())->toBe(2)
        ->and($meeting->evidences()->sole()->disk)->toBe(config('compliance.meetings.evidences.disk'));
});

it('reutiliza asistentes por correo y actualiza su nombre y cargo', function () {
    $existing = MeetingAssistant::factory()->create(['email' => 'ana@example.test', 'position' => 'Antes']);

    app(SaveMeeting::class)->handle(userWithRole('Empleados'), meetingData());

    expect(MeetingAssistant::count())->toBe(2)
        ->and($existing->fresh()?->position)->toBe('Oficial');
});

it('editar reinicia las firmas, como en v1', function () {
    $user = userWithRole('Empleados');
    $meeting = app(SaveMeeting::class)->handle($user, meetingData());
    $flow = app(SignatureFlow::class);
    $flow->sign($flow->token($meeting, $meeting->assistants->first(), 'approve'), null, null, null);

    app(SaveMeeting::class)->handle($user, meetingData(['name' => 'Comité (corregido)']), $meeting->fresh());

    expect($meeting->fresh()?->signature_status)->toBe(MeetingSignatureStatus::NoneSigned)
        ->and($meeting->signatures()->whereNotNull('approved')->count())->toBe(0);
});

it('valida fecha no futura y correos sin repetir', function () {
    $user = userWithRole('Empleados');

    expect(fn () => app(SaveMeeting::class)->handle($user, meetingData(['date' => now()->addDay()->toDateString()])))->toThrow(ValidationException::class);

    $repeated = meetingData();
    $repeated['assistants'][1]['email'] = 'ANA@example.test';
    expect(fn () => app(SaveMeeting::class)->handle($user, $repeated))->toThrow(ValidationException::class);
});

it('cada quien ve sus actas; con can_view_all_actas, todas', function () {
    $owner = userWithRole('Empleados');
    $mine = MeetingDocument::factory()->for($owner)->create();
    $other = MeetingDocument::factory()->create();

    actingAs($owner);
    livewire(ListMeetingDocuments::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$other]);

    $supervisor = User::factory()->withRole('Empleados')->create(['can_view_all_actas' => true]);
    actingAs($supervisor);
    livewire(ListMeetingDocuments::class)->assertCanSeeTableRecords([$mine, $other]);
});

it('no se edita el acta de otra persona', function () {
    $other = MeetingDocument::factory()->create();

    actingAs(userWithRole('Empleados'))->get("/meeting-documents/{$other->getKey()}/edit")->assertNotFound();
});

it('quien no tiene permiso de actas no entra', function () {
    actingAs(userWithRole('Standard'))->get('/meeting-documents')->assertForbidden();
});

it('crea un acta desde el formulario con el organizador por defecto', function () {
    $user = userWithRole('Empleados');
    actingAs($user);

    $page = livewire(CreateMeetingDocument::class);
    expect(array_values($page->get('data.assistants'))[0]['email'])->toBe($user->email);

    $page->fillForm(meetingData())
        ->call('create')
        ->assertHasNoFormErrors();

    expect(MeetingDocument::where('user_id', $user->id)->count())->toBe(1);
});

it('el estado de firmas muestra cada asistente sin cargas perezosas', function () {
    $user = userWithRole('Empleados');
    $meeting = app(SaveMeeting::class)->handle($user, meetingData());
    actingAs($user);

    livewire(ListMeetingDocuments::class)
        ->mountAction(TestAction::make('signatures')->table($meeting))
        ->assertMountedActionModalSee(['Ana Pérez', 'Luis Gómez']);
});

it('el organizador queda fijo y no se ofrece a los demás asistentes', function () {
    actingAs(userWithRole('Empleados'));

    $form = livewire(CreateMeetingDocument::class);
    $rows = $form->get('data.assistants');
    $organizerRow = array_key_first($rows);

    expect($rows[$organizerRow]['type'])->toBe('Organizador');
    $form->assertFormFieldDisabled("assistants.{$organizerRow}.type");

    $form->fillForm(['assistants' => [...$rows, ['fullname' => 'Luis', 'position' => 'Gerente', 'email' => 'luis@example.test', 'type' => 'Participante']]]);
    $other = array_key_last($form->get('data.assistants'));

    $form->assertFormFieldEnabled("assistants.{$other}.type")
        ->assertFormFieldExists("assistants.{$other}.type", fn ($field) => ! array_key_exists('Organizador', $field->getOptions()));
});

it('guarda documentos de evidencia con su nombre original y acepta PDF, Word y Excel', function () {
    $meeting = app(SaveMeeting::class)->handle(userWithRole('Empleados'), meetingData([
        'evidences' => ['x/evidences/a1.pdf', 'x/evidences/b2.xlsx'],
        'evidence_names' => ['x/evidences/a1.pdf' => 'Acta firmada.pdf', 'x/evidences/b2.xlsx' => 'Matriz de riesgos.xlsx'],
    ]));

    expect($meeting->evidences()->pluck('original_name')->sort()->values()->all())->toBe(['Acta firmada.pdf', 'Matriz de riesgos.xlsx'])
        ->and(config('compliance.meetings.evidences.accepted_types'))->toContain(
            'application/pdf',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
});
