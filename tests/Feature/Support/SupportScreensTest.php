<?php

use App\Enums\Permission;
use App\Enums\Support\TicketStatus;
use App\Filament\Pages\Support\SupportReports;
use App\Filament\Pages\Support\SupportSettings;
use App\Filament\Resources\Support\Categories\CategoryResource;
use App\Filament\Resources\Support\Categories\Pages\ManageCategories;
use App\Filament\Resources\Support\MyTickets\MyTicketResource;
use App\Filament\Resources\Support\MyTickets\Pages\ListMyTickets;
use App\Filament\Resources\Support\MyTickets\Pages\ViewMyTicket;
use App\Filament\Resources\Support\Tickets\Pages\ListTickets;
use App\Filament\Resources\Support\Tickets\Pages\ViewTicket;
use App\Filament\Resources\Support\Tickets\TicketResource;
use App\Models\Support\CannedResponse;
use App\Models\Support\Category;
use App\Models\Support\Message;
use App\Models\Support\Setting;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Services\Support\TicketAssignmentService;
use App\Services\Support\TicketService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Livewire\livewire;

beforeEach(function () {
    seedConfiguration();
    Mail::fake();
    Storage::fake(config('support.attachments_disk'));
});

function supportAgent(): User
{
    $user = userWithRole('Standard');
    $user->givePermissionTo(Permission::SupportAgent->value);

    return $user->fresh() ?? $user;
}

function pdfUpload(string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n");
}

/** @param  list<UploadedFile>  $files */
function openTicket(User $requester, array $files = []): Ticket
{
    return app(TicketService::class)->create($requester, [
        'category_id' => Category::query()->where('name', 'Otro')->value('id'),
        'subject' => 'No puedo descargar el concepto',
        'description' => 'Al pulsar el botón de descarga aparece una página en blanco.',
    ], $files);
}

it('siembra las categorías iniciales de soporte con sus campos adicionales', function () {
    expect(Category::query()->count())->toBe(6)
        ->and(Category::query()->where('name', 'Error en la plataforma')->value('form_fields'))->toHaveCount(2);
});

it('cualquier usuario crea un ticket con los campos de la categoría y lo ve en Mis tickets', function () {
    $client = userWithRole('Standard');
    actingAs($client);
    $category = Category::query()->where('name', 'Error en la plataforma')->firstOrFail();

    livewire(ListMyTickets::class)
        ->callAction(TestAction::make('create')->table(), data: [
            'category_id' => $category->id,
            'subject' => 'Error al guardar',
            'description' => 'La pantalla de nueva solicitud no guarda los cambios.',
            'extra_data' => ['screen' => 'Nueva solicitud', 'browser' => 'Edge'],
        ])
        ->assertHasNoActionErrors();

    $ticket = Ticket::query()->sole();
    expect($ticket->requester_id)->toBe($client->id)
        ->and($ticket->extra_data)->toBe(['screen' => 'Nueva solicitud', 'browser' => 'Edge'])
        ->and($ticket->status)->toBe(TicketStatus::Open);

    livewire(ListMyTickets::class)->assertCanSeeTableRecords([$ticket]);
});

it('los errores de negocio del servicio se muestran y no crean el ticket', function () {
    actingAs(userWithRole('Standard'));
    $category = Category::query()->where('name', 'Error en la plataforma')->firstOrFail();

    livewire(ListMyTickets::class)
        ->callAction(TestAction::make('create')->table(), data: [
            'category_id' => $category->id,
            'subject' => 'Error',
            'description' => 'Descripción suficientemente larga del error.',
            'extra_data' => ['browser' => 'Netscape'],
        ]);

    expect(Ticket::query()->count())->toBe(0);
});

it('Mis tickets solo muestra los propios y no abre los ajenos', function () {
    $mine = openTicket($client = userWithRole('Standard'));
    $other = openTicket(userWithRole('Standard'));
    actingAs($client);

    livewire(ListMyTickets::class, ['activeTab' => 'all'])
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$other]);

    get(MyTicketResource::getUrl('view', ['record' => $other]))->assertNotFound();
    get(MyTicketResource::getUrl('view', ['record' => $mine]))->assertOk()->assertSee('No puedo descargar el concepto');
});

it('las capturas de pantalla o de la cámara se adjuntan al ticket y a la respuesta', function () {
    $client = userWithRole('Standard');
    actingAs($client);

    livewire(ListMyTickets::class)
        ->mountAction(TestAction::make('create')->table())
        ->assertMountedActionModalSee([__('ui.capture.screenshot'), __('ui.capture.camera')])
        ->set('captures', [UploadedFile::fake()->image('captura-20261127-100000.png')])
        ->fillForm([
            'category_id' => Category::query()->where('name', 'Otro')->value('id'),
            'subject' => 'La pantalla queda en blanco',
            'description' => 'Adjunto la captura de lo que veo al abrir el informe.',
        ])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertSet('captures', []);

    $ticket = Ticket::query()->sole();
    expect($ticket->attachments()->pluck('original_name')->all())->toBe(['captura-20261127-100000.png']);

    // Los adjuntos de la solicitud inicial se ven en la conversación.
    get(MyTicketResource::getUrl('view', ['record' => $ticket]))->assertOk()->assertSee('captura-20261127-100000.png');

    livewire(ViewMyTicket::class, ['record' => $ticket->getRouteKey()])
        ->mountAction('reply')
        ->set('captures', [UploadedFile::fake()->image('foto-celular.jpg')])
        ->fillForm(['body' => 'Otra foto desde el celular.'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($ticket->attachments()->count())->toBe(2);
});

it('al abrir de nuevo el formulario se descartan capturas que no se enviaron', function () {
    actingAs(userWithRole('Standard'));

    livewire(ListMyTickets::class)
        ->set('captures', [UploadedFile::fake()->image('vieja.png')])
        ->mountAction(TestAction::make('create')->table())
        ->assertSet('captures', []);
});

it('el solicitante responde y califica cuando el ticket está resuelto', function () {
    $ticket = openTicket($client = userWithRole('Standard'));
    $agent = supportAgent();
    app(TicketAssignmentService::class)->selfAssign($ticket, $agent);
    actingAs($client);

    livewire(ViewMyTicket::class, ['record' => $ticket->getRouteKey()])
        ->assertActionHidden('rate')
        ->callAction('reply', data: ['body' => 'Adjunto más detalle del problema.'])
        ->assertHasNoActionErrors();

    expect(Message::query()->where('author_id', $client->id)->count())->toBe(1);

    actingAs($agent);
    livewire(ViewTicket::class, ['record' => $ticket->getRouteKey()])
        ->callAction('resolve', data: ['note' => 'Se corrigió la descarga.']);
    expect($ticket->fresh()?->status)->toBe(TicketStatus::Resolved);

    actingAs($client);
    livewire(ViewMyTicket::class, ['record' => $ticket->getRouteKey()])
        ->callAction('rate', data: ['rating' => 5, 'comment' => 'Rápido'])
        ->assertHasNoActionErrors();

    expect($ticket->fresh()?->rating)->toBe(5);
});

it('la bandeja del equipo exige permiso de soporte', function () {
    actingAs(userWithRole('Standard'));

    get(TicketResource::getUrl('index'))->assertForbidden();
});

it('un agente ve los sin asignar y los suyos, nunca los propios ni los de otro agente', function () {
    $agent = supportAgent();
    $unassigned = openTicket(userWithRole('Standard'));
    $ofOther = openTicket(userWithRole('Standard'));
    app(TicketAssignmentService::class)->selfAssign($ofOther, supportAgent());
    $own = openTicket($agent);
    actingAs($agent);

    livewire(ListTickets::class, ['activeTab' => 'all'])
        ->assertCanSeeTableRecords([$unassigned])
        ->assertCanNotSeeTableRecords([$ofOther, $own]);

    get(TicketResource::getUrl('view', ['record' => $ofOther]))->assertNotFound();
});

it('un supervisor ve todos los tickets del equipo', function () {
    $manager = userWithRole('soporte_administrativo');
    $ofAgent = openTicket(userWithRole('Standard'));
    app(TicketAssignmentService::class)->selfAssign($ofAgent, supportAgent());
    actingAs($manager);

    livewire(ListTickets::class, ['activeTab' => 'all'])->assertCanSeeTableRecords([$ofAgent]);
});

it('el agente toma el ticket, responde con una respuesta predefinida y deja una nota interna', function () {
    $ticket = openTicket($client = userWithRole('Standard'));
    $agent = supportAgent();
    $canned = CannedResponse::query()->create(['title' => 'Saludo', 'body' => 'Hola, ya revisamos tu caso.', 'active' => true]);
    actingAs($agent);

    livewire(ListTickets::class)->callTableAction('selfAssign', $ticket);
    expect($ticket->fresh()?->assigned_to)->toBe($agent->id);

    livewire(ViewTicket::class, ['record' => $ticket->getRouteKey()])
        ->mountAction('reply')
        ->fillForm(['canned' => (string) $canned->id])
        ->assertSchemaStateSet(['body' => 'Hola, ya revisamos tu caso.'])
        ->callMountedAction()
        ->callAction('internalNote', data: ['body' => 'Revisar con desarrollo.']);

    expect(Message::query()->where('is_internal', false)->where('author_id', $agent->id)->value('body'))->toBe('Hola, ya revisamos tu caso.')
        ->and(Message::query()->where('is_internal', true)->count())->toBe(1);

    actingAs($client);
    get(MyTicketResource::getUrl('view', ['record' => $ticket]))
        ->assertOk()
        ->assertSee('Hola, ya revisamos tu caso.')
        ->assertDontSee('Revisar con desarrollo.');
});

it('cerrar como duplicado pide el ticket original del mismo solicitante', function () {
    $original = openTicket($client = userWithRole('Standard'));
    $duplicate = openTicket($client);
    $agent = supportAgent();
    app(TicketAssignmentService::class)->selfAssign($duplicate, $agent);
    actingAs($agent);

    livewire(ViewTicket::class, ['record' => $duplicate->getRouteKey()])
        ->callAction('close', data: ['reason' => 'duplicate'])
        ->assertHasActionErrors(['duplicate_of' => 'required']);

    livewire(ViewTicket::class, ['record' => $duplicate->getRouteKey()])
        ->callAction('close', data: ['reason' => 'duplicate', 'duplicate_of' => $original->id])
        ->assertHasNoActionErrors();

    expect($duplicate->fresh()?->status)->toBe(TicketStatus::Closed);
});

it('los adjuntos solo los descarga quien puede ver el ticket y los de notas internas solo el equipo', function () {
    $ticket = openTicket($client = userWithRole('Standard'), [pdfUpload('captura.pdf')]);
    $agent = supportAgent();
    app(TicketAssignmentService::class)->selfAssign($ticket, $agent);
    $note = app(TicketService::class)->reply($ticket->fresh() ?? $ticket, $agent, 'Nota con soporte', [pdfUpload('interno.pdf')], true);

    $public = $ticket->attachments()->whereNull('message_id')->first() ?? $ticket->attachments()->where('message_id', '!=', $note->id)->firstOrFail();
    $internal = $note->attachments()->firstOrFail();

    actingAs($client);
    get(route('support.attachments.download', $public))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    get(route('support.attachments.download', $internal))->assertNotFound();

    actingAs(userWithRole('Standard'));
    get(route('support.attachments.download', $public))->assertNotFound();

    actingAs($agent);
    get(route('support.attachments.download', $internal))->assertOk();
});

it('los enlaces de los correos ya enviados llevan a las pantallas nuevas', function () {
    $ticket = openTicket($client = userWithRole('Standard'));
    actingAs($client);

    get('/soporte/'.$ticket->id)->assertRedirect(MyTicketResource::getUrl('view', ['record' => $ticket]));
    get('/soporte/admin/ticket/'.$ticket->id)->assertRedirect(TicketResource::getUrl('view', ['record' => $ticket]));
});

it('los ajustes de soporte se guardan en la base y solo con permiso', function () {
    actingAs(userWithRole('Standard'));
    get(SupportSettings::getUrl())->assertForbidden();

    actingAs(userWithRole('soporte_administrativo'));
    livewire(SupportSettings::class)
        ->fillForm(['reopen_window_days' => 5, 'attachments_max_mb' => 2, 'business_days' => [1, 2, 3]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect((int) Setting::get('reopen_window_days'))->toBe(5)
        ->and((int) Setting::get('attachments_max_kb'))->toBe(2048)
        ->and(Setting::get('business_days'))->toBe('1,2,3');
});

it('las categorías se administran con support.settings y la que tiene tickets no se borra', function () {
    actingAs(userWithRole('Standard'));
    get(CategoryResource::getUrl())->assertForbidden();

    $used = Category::query()->where('name', 'Otro')->firstOrFail();
    openTicket(userWithRole('Standard'));
    actingAs(userWithRole('soporte_administrativo'));

    livewire(ManageCategories::class)
        ->callAction(TestAction::make('create')->table(), data: [
            'name' => 'Capacitación',
            'first_response_hours' => 8,
            'form_fields' => [['key' => 'tema', 'label' => 'Tema', 'type' => 'select', 'required' => true, 'options' => ['DD', 'Actas']]],
        ])
        ->assertHasNoActionErrors()
        ->assertTableActionHidden('delete', $used);

    expect(Category::query()->where('name', 'Capacitación')->value('form_fields'))
        ->toBe([['key' => 'tema', 'label' => 'Tema', 'type' => 'select', 'required' => true, 'options' => ['DD', 'Actas']]]);
});

it('los reportes de soporte se ven y se exportan con permiso', function () {
    actingAs(userWithRole('Standard'));
    get(SupportReports::getUrl())->assertForbidden();

    openTicket(userWithRole('Standard'));
    actingAs(userWithRole('soporte_administrativo'));

    get(SupportReports::getUrl())->assertOk()->assertSee('Control de atención');
    livewire(SupportReports::class)->callAction('export')->assertFileDownloaded();
});

it('el detalle del ticket muestra el encabezado, la conversación y el historial; el cliente no ve datos internos', function () {
    $client = userWithRole('Standard');
    $ticket = openTicket($client);
    $agent = supportAgent();
    app(TicketAssignmentService::class)->selfAssign($ticket, $agent);

    actingAs($agent);
    livewire(ViewTicket::class, ['record' => $ticket->getRouteKey()])
        ->assertSee(['No puedo descargar el concepto', __('support.summary.requester'), __('support.summary.priority'), __('support.history')])
        ->assertSee('Al pulsar el botón de descarga aparece una página en blanco.')
        ->assertSeeHtml('alena-chat-bubble');

    actingAs($client);
    livewire(ViewMyTicket::class, ['record' => $ticket->getRouteKey()])
        ->assertSee(['No puedo descargar el concepto', __('support.you')])
        ->assertDontSee([__('support.summary.requester'), __('support.summary.priority')]);
});

it('nadie ve "Tomar ticket" en un ticket que ya tiene agente, ni siquiera Root', function () {
    $ticket = openTicket(userWithRole('Standard'));
    app(TicketAssignmentService::class)->selfAssign($ticket, supportAgent());

    actingAs(userWithRole('Root'));
    livewire(ViewTicket::class, ['record' => $ticket->getRouteKey()])->assertActionHidden('selfAssign');
    livewire(ListTickets::class)->set('activeTab', 'all')->assertActionHidden(TestAction::make('selfAssign')->table($ticket->fresh()));
});
