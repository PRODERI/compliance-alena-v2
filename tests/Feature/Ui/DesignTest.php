<?php

use App\Enums\ServiceRequestStatus;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\ServiceRequests\Pages\ListServiceRequests;
use App\Filament\Resources\ServiceRequests\ServiceRequestResource;
use App\Filament\Widgets\QuickActionsWidget;
use App\Filament\Widgets\SemaforoWidget;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\ServiceRequests\ServiceRequestTimeline;
use Filament\Actions\Testing\TestAction;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Livewire\livewire;

beforeEach(fn () => seedConfiguration());

it('el acceso muestra el semáforo explicado y las ayudas, sin la marca de PRODERI', function () {
    get('/login')->assertOk()
        ->assertSee(__('ui.auth.tagline'))
        ->assertSee(__('ui.auth.legend_red'))
        ->assertSee(__('ui.auth.login_help'))
        ->assertDontSee('PRODERI')
        ->assertDontSee('logo-alena-blanco');

    get('/password-reset/request')->assertOk()->assertSee(__('ui.auth.request_subheading'));
});

it('el panel del acceso lleva la foto de v1, configurable y opcional', function () {
    get('/login')->assertOk()->assertSee("--alena-auth-image: url('".asset('img/login-fondo.jpg')."')", false);

    config(['branding.login_image' => '']);
    get('/login')->assertOk()->assertDontSee('--alena-auth-image', false);
});

it('el escritorio saluda por el nombre y ofrece solo lo que el usuario puede abrir', function () {
    $client = userWithRole('Standard');
    $client->update(['name' => 'ANA MARIA']);
    actingAs($client);

    livewire(Dashboard::class)->assertSee('Hola, Ana.');
    livewire(QuickActionsWidget::class)
        ->assertSee(__('ui.actions.new_request')[0])
        ->assertSee(ServiceRequestResource::getUrl('create'))
        ->assertDontSee(__('ui.actions.unattended')[0]);

    // Root puede crear (Gate::before) pero no entra a "Mis solicitudes": no se le ofrece un enlace roto.
    actingAs(userWithRole('Root'));
    livewire(QuickActionsWidget::class)->assertDontSee(__('ui.actions.new_request')[0]);
});

it('el semáforo cuenta las solicitudes del mes por el color de su resultado', function () {
    $client = userWithRole('Standard');
    $create = fn (array $values) => ServiceRequest::factory()->for($client)->create($values);
    $create(['status' => ServiceRequestStatus::Done, 'result' => 'Favorable']);
    $create(['status' => ServiceRequestStatus::Done, 'result' => 'Desfavorable']);
    $create(['status' => ServiceRequestStatus::Pending]);
    $create(['status' => ServiceRequestStatus::Rejected]);
    $create(['status' => ServiceRequestStatus::Done, 'result' => 'Favorable', 'created_at' => now()->subMonths(2)]);
    actingAs($client);

    /** @var SemaforoWidget $widget */
    $widget = livewire(SemaforoWidget::class)->instance();

    expect($widget->counts())->toBe(['green' => 1, 'yellow' => 1, 'red' => 1]);
});

it('el historial no le menciona la IA a quien no es del equipo de operación', function () {
    $client = userWithRole('Standard');
    $request = ServiceRequest::factory()->for($client)->create();
    $request->forceFill(['ai_response_status' => 'Pendiente'])->save();

    $titles = fn (?User $viewer) => collect(app(ServiceRequestTimeline::class)->for($request, $viewer))->pluck('title')->all();

    expect($titles(userWithRole('Operador')))->toContain('Llegó la respuesta de la IA')
        ->and($titles($client))->not->toContain('Llegó la respuesta de la IA')
        ->and(implode(' ', $titles($client)))->not->toContain('IA');
});

it('los estados llevan ícono además del color', function () {
    foreach (ServiceRequestStatus::cases() as $status) {
        expect($status->getIcon())->not->toBeNull();
    }

    expect(ServiceRequestStatus::Rejected->getColor())->toBe('danger')
        ->and(ServiceRequestStatus::InProcess->getColor())->toBe('warning');
});

it('el cliente ve el seguimiento con sus pasos, sin nombres del equipo interno ni la IA', function () {
    $client = userWithRole('Standard');
    $operator = userWithRole('Operador');
    $operator->update(['name' => 'PEDRO', 'lastname' => 'ANALISTA']);
    $request = ServiceRequest::factory()->for($client)->create();

    actingAs($operator);
    $request->forceFill(['user_operador_id' => $operator->id, 'status' => ServiceRequestStatus::InProcess, 'ai_response_status' => 'Pendiente'])->save();

    actingAs($client);
    livewire(ListServiceRequests::class)
        ->mountAction(TestAction::make('tracking')->table($request))
        ->assertMountedActionModalSee([__('ui.tracking.steps.analysis'), __('ui.tracking.now'), __('ui.tracking.status_help.2'), 'Operador asignado', __('ui.tracking.team')])
        ->assertMountedActionModalDontSee(['PEDRO', 'IA']);
});
