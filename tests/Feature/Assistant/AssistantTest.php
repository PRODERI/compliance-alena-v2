<?php

use App\Filament\Pages\Assistant\AssistantSettings;
use App\Filament\Resources\Assistant\Conversations\Pages\ViewConversation;
use App\Filament\Resources\Support\MyTickets\Pages\ListMyTickets;
use App\Livewire\AssistantWidget;
use App\Models\Assistant\Conversation;
use App\Models\Assistant\Message;
use App\Models\Assistant\Section;
use App\Models\Assistant\Setting;
use App\Services\Assistant\AssistantService;
use App\Services\Assistant\AssistantUnavailable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\travel;
use function Pest\Livewire\livewire;

beforeEach(function () {
    seedConfiguration();
    config(['assistant.providers.openai.key' => 'test-key', 'assistant.providers.anthropic.key' => 'test-key']);
});

/** Respuesta de OpenAI en streaming (server-sent events), partida en fragmentos como llega de verdad. */
function fakeOpenAi(string $answer = 'Ve a Solicitudes y pulsa **Nueva solicitud**.'): void
{
    $events = [['type' => 'response.created']];
    foreach (mb_str_split($answer, 7) as $piece) {
        $events[] = ['type' => 'response.output_text.delta', 'delta' => $piece];
    }
    $events[] = ['type' => 'response.completed'];

    Http::fake(['api.openai.com/*' => fn () => Http::response(
        collect($events)->map(fn (array $e) => "event: {$e['type']}
data: ".json_encode($e, JSON_UNESCAPED_UNICODE).'

')->implode(''),
        200,
        ['Content-Type' => 'text/event-stream'],
    )]);
}

it('a cada persona le da solo las secciones del manual que permiten sus permisos', function () {
    $assistant = app(AssistantService::class);

    $client = $assistant->instructionsFor(userWithRole('Standard'));
    $operator = $assistant->instructionsFor(userWithRole('Operador'));

    expect($client)->toContain('Pedir una consulta (nueva solicitud)', 'Soporte: pedir ayuda con un ticket', 'Es usuario de un cliente.')
        ->and(str_contains($client, 'Atender solicitudes (bandejas del analista)'))->toBeFalse()
        ->and(str_contains($client, 'Respuesta IA'))->toBeFalse()
        ->and(str_contains($client, 'Configuración general'))->toBeFalse()
        ->and($operator)->toContain('Atender solicitudes (bandejas del analista)')
        ->and(str_contains($operator, 'Configuración general'))->toBeFalse();
});

it('responde con OpenAI enviando las instrucciones y la conversación, y guarda los mensajes', function () {
    fakeOpenAi();
    $user = userWithRole('Standard');

    $answer = app(AssistantService::class)->ask($user, '¿Cómo creo una solicitud?');

    expect($answer->content)->toBe('Ve a Solicitudes y pulsa **Nueva solicitud**.')
        ->and($answer->provider)->toBe('openai')
        ->and(Message::query()->where('conversation_id', $answer->conversation_id)->pluck('role')->all())->toBe(['user', 'assistant']);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.openai.com/v1/responses'
        && $request['stream'] === true
        && $request->hasHeader('Authorization', 'Bearer test-key')
        && $request['model'] === Setting::get('model')
        && $request['input'][0]['role'] === 'developer'
        && str_contains($request['input'][0]['content'], 'Pedir una consulta')
        && end($request->data()['input'])['content'] === '¿Cómo creo una solicitud?');
});

it('usa Anthropic si se elige ese proveedor en la configuración', function () {
    Setting::set('provider', 'anthropic');
    Setting::set('model', 'claude-sonnet-5-5');
    Http::fake(['api.anthropic.com/*' => Http::response(implode('', [
        'event: message_start
data: '.json_encode(['type' => 'message_start']).'

',
        'event: content_block_delta
data: '.json_encode(['type' => 'content_block_delta', 'delta' => ['type' => 'text_delta', 'text' => 'Desde ']]).'

',
        'event: content_block_delta
data: '.json_encode(['type' => 'content_block_delta', 'delta' => ['type' => 'text_delta', 'text' => 'Perfil.']]).'

',
        'event: message_stop
data: '.json_encode(['type' => 'message_stop']).'

',
    ]), 200, ['Content-Type' => 'text/event-stream'])]);

    $answer = app(AssistantService::class)->ask(userWithRole('Standard'), '¿Dónde cambio mi contraseña?');

    expect($answer->content)->toBe('Desde Perfil.')->and($answer->provider)->toBe('anthropic');
    Http::assertSent(fn (Request $request) => $request->hasHeader('x-api-key', 'test-key') && is_string($request['system']));
});

it('sin clave o con el proveedor caído responde con un mensaje amable', function () {
    config(['assistant.providers.openai.key' => null]);

    expect(fn () => app(AssistantService::class)->ask(userWithRole('Standard'), 'Hola'))
        ->toThrow(AssistantUnavailable::class, __('assistant.errors.unavailable'));
});

it('respeta el límite de preguntas por hora', function () {
    fakeOpenAi();
    Setting::set('hourly_limit', 1);
    $user = userWithRole('Standard');

    app(AssistantService::class)->ask($user, 'Primera');

    expect(fn () => app(AssistantService::class)->ask($user, 'Segunda'))
        ->toThrow(AssistantUnavailable::class, __('assistant.errors.limit'));
});

it('el botón flotante está en toda la app y se oculta si se apaga', function () {
    actingAs(userWithRole('Standard'));
    get('/')->assertOk()->assertSee(__('assistant.widget.open'));

    Setting::set('enabled', false);
    get('/')->assertOk()->assertDontSee(__('assistant.widget.open'));
});

it('el chat responde y, si no se resolvió, abre el ticket con la pregunta ya escrita', function () {
    fakeOpenAi();
    actingAs(userWithRole('Standard'));

    livewire(AssistantWidget::class)
        ->call('send', '¿Cómo creo una solicitud?')
        ->call('$refresh')
        ->assertSee('Nueva solicitud')
        ->assertSet('error', null)
        ->call('openTicket')
        ->assertRedirect();

    Livewire::withQueryParams(['asistente' => 1])->test(ListMyTickets::class)
        ->call('mountDefaultActions')
        ->assertSet('mountedActions.0.name', 'create')
        ->assertSet('mountedActions.0.data.subject', __('assistant.ticket.subject', ['question' => '¿Cómo creo una solicitud?']));
});

it('la configuración, el manual y las conversaciones son solo para Root', function () {
    actingAs(userWithRole('Admin'));
    get(AssistantSettings::getUrl())->assertForbidden();
    get('/asistente/manual')->assertForbidden();
    get('/asistente/conversaciones')->assertForbidden();

    actingAs(userWithRole('Root'));
    get(AssistantSettings::getUrl())->assertOk()->assertSee(__('assistant.settings.system_prompt'));
    get('/asistente/manual')->assertOk()->assertSee('Pedir una consulta (nueva solicitud)');
    get('/asistente/conversaciones')->assertOk();
});

it('Root guarda los ajustes y convierte una buena respuesta en sección del manual', function () {
    actingAs(userWithRole('Root'));

    livewire(AssistantSettings::class)
        ->fillForm(['provider' => 'openai', 'model' => 'gpt-6-luna', 'hourly_limit' => 10])
        ->call('save')
        ->assertHasNoFormErrors();
    expect(Setting::get('model'))->toBe('gpt-6-luna')->and(Setting::int('hourly_limit'))->toBe(10);

    $conversation = Conversation::create(['user_id' => userWithRole('Standard')->id]);
    $conversation->messages()->create(['role' => Message::USER, 'content' => '¿Cómo descargo el Excel?']);
    $conversation->messages()->create(['role' => Message::ASSISTANT, 'content' => 'Reportes → Generar informes → Descargar Excel.']);

    livewire(ViewConversation::class, ['record' => $conversation->getKey()])
        ->callAction('toManual', ['permission' => 'service.report'])
        ->assertHasNoActionErrors();

    $section = Section::query()->where('title', '¿Cómo descargo el Excel?')->sole();

    expect($section->body)->toBe('Reportes → Generar informes → Descargar Excel.')
        ->and($section->permission)->toBe('service.report');
});

it('borra las conversaciones más viejas que los días configurados', function () {
    Setting::set('retention_days', 30);
    $old = Conversation::create(['user_id' => userWithRole('Standard')->id]);
    $old->forceFill(['updated_at' => now()->subDays(31)])->saveQuietly();
    $recent = Conversation::create(['user_id' => userWithRole('Standard')->id]);

    artisan('assistant:prune')->assertSuccessful();

    expect(Conversation::query()->pluck('id')->all())->toBe([$recent->id]);
});

it('si el proveedor falla no guarda la pregunta suelta', function () {
    Http::fake(['api.openai.com/*' => Http::response([], 500)]);

    expect(fn () => app(AssistantService::class)->ask(userWithRole('Standard'), 'Hola'))->toThrow(AssistantUnavailable::class)
        ->and(Message::query()->count())->toBe(0)
        ->and(Conversation::query()->count())->toBe(0);
});

it('Root guarda la clave del proveedor cifrada, nunca se vuelve a mostrar y se usa al responder', function () {
    config(['assistant.providers.openai.key' => null]);
    actingAs(userWithRole('Root'));

    livewire(AssistantSettings::class)
        ->fillForm(['provider' => 'openai', 'api_key' => 'sk-prueba-1234'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSet('data.api_key', null)
        ->assertDontSee('sk-prueba-1234')
        ->assertSee('••••1234');

    $raw = (string) Setting::query()->where('key', 'api_key_openai')->value('value');
    expect($raw)->not->toContain('sk-prueba')
        ->and(Crypt::decryptString($raw))->toBe('sk-prueba-1234');

    fakeOpenAi();
    app(AssistantService::class)->ask(userWithRole('Standard'), 'Hola');
    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer sk-prueba-1234'));

    // Guardar sin escribir la clave la conserva.
    livewire(AssistantSettings::class)->fillForm(['hourly_limit' => 5])->call('save');
    expect(Setting::storedApiKey('openai'))->toBe('sk-prueba-1234');
});

it('una clave guardada que no se puede descifrar se trata como faltante', function () {
    config(['assistant.providers.openai.key' => null]);
    Setting::set('api_key_openai', 'no-es-un-texto-cifrado');

    expect(Setting::apiKey('openai'))->toBeNull()
        ->and(fn () => app(AssistantService::class)->ask(userWithRole('Standard'), 'Hola'))->toThrow(AssistantUnavailable::class);
});

it('entrega la respuesta por partes mientras se escribe y la guarda completa', function () {
    fakeOpenAi('Primero abre Solicitudes. Luego pulsa Nueva solicitud.');
    $pieces = [];

    $answer = app(AssistantService::class)->ask(userWithRole('Standard'), '¿Cómo pido una consulta?', null, function (string $delta) use (&$pieces) {
        $pieces[] = $delta;
    });

    expect(count($pieces))->toBeGreaterThan(3)
        ->and(implode('', $pieces))->toBe('Primero abre Solicitudes. Luego pulsa Nueva solicitud.')
        ->and($answer->content)->toBe('Primero abre Solicitudes. Luego pulsa Nueva solicitud.');
});

it('un error dentro del streaming se muestra amable y no guarda nada', function () {
    Http::fake(['api.openai.com/*' => Http::response(
        'data: '.json_encode(['type' => 'response.output_text.delta', 'delta' => 'Hola']).'

data: '.json_encode(['type' => 'error', 'message' => 'rate limit']).'

',
        200,
        ['Content-Type' => 'text/event-stream'],
    )]);

    expect(fn () => app(AssistantService::class)->ask(userWithRole('Standard'), 'Hola'))
        ->toThrow(AssistantUnavailable::class, __('assistant.errors.unavailable'))
        ->and(Message::query()->count())->toBe(0);
});

it('el modelo se elige de una lista de recomendados por proveedor', function () {
    actingAs(userWithRole('Root'));

    livewire(AssistantSettings::class)
        ->assertFormFieldExists('model', fn ($field) => array_key_exists('gpt-6-luna', $field->getOptions()))
        ->fillForm(['provider' => 'anthropic'])
        ->assertSchemaStateSet(['model' => 'claude-sonnet-5-5'])
        ->assertFormFieldExists('model', fn ($field) => array_key_exists('claude-haiku-5-5', $field->getOptions()));
});

it('una conversación sin actividad se cierra sola con la despedida y la siguiente pregunta empieza una nueva', function () {
    fakeOpenAi();
    $user = userWithRole('Standard');
    actingAs($user);
    $first = app(AssistantService::class)->ask($user, '¿Cómo creo una solicitud?');
    session()->put('assistant.conversation_id', $first->conversation_id);
    $conversation = Conversation::query()->findOrFail($first->conversation_id);

    // Aún no pasa el tiempo: no se cierra.
    livewire(AssistantWidget::class)->call('closeIdle');
    expect($conversation->fresh()?->isClosed())->toBeFalse();

    // Pasados los minutos configurados, se despide y queda terminada.
    travel(Setting::int('auto_close_minutes') + 1)->minutes();
    livewire(AssistantWidget::class)
        ->assertSee(__('assistant.default_closing'))
        ->assertSee(__('assistant.widget.ended'));
    expect($conversation->fresh()?->isClosed())->toBeTrue()
        ->and($conversation->messages()->reorder()->latest('id')->value('content'))->toBe(__('assistant.default_closing'));

    // La siguiente pregunta va a una conversación nueva.
    $next = app(AssistantService::class)->ask($user, '¿Y dónde descargo el informe?', $conversation->fresh());
    expect($next->conversation_id)->not->toBe($conversation->id);
});

it('la tarea programada cierra las conversaciones abandonadas y deja las activas', function () {
    $user = userWithRole('Standard');
    $idle = Conversation::create(['user_id' => $user->id]);
    $idle->forceFill(['updated_at' => now()->subMinutes(Setting::int('auto_close_minutes') + 5)])->saveQuietly();
    $active = Conversation::create(['user_id' => $user->id]);

    artisan('assistant:close-idle')->assertSuccessful();

    expect($idle->fresh()?->isClosed())->toBeTrue()
        ->and($idle->messages()->count())->toBe(1)
        ->and($active->fresh()?->isClosed())->toBeFalse();
});

it('el tiempo de cierre va fuera de x-data para que el chat no se cierre al terminar de responder', function () {
    $user = userWithRole('Standard');
    actingAs($user);
    $conversation = Conversation::create(['user_id' => $user->id]);
    $conversation->messages()->create(['role' => Message::USER, 'content' => 'Hola']);
    session()->put('assistant.conversation_id', $conversation->id);

    $html = livewire(AssistantWidget::class)->html();

    expect($html)->toMatch('/data-closes-in-ms="\d+"/')
        ->and($html)->toContain('this.$el.dataset.closesInMs');
});
