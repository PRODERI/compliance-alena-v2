<?php

use App\Enums\ServiceRequestStatus;
use App\Filament\Pages\RequestHistory;
use App\Mail\ServiceRequests\DdiDocumentsReminder;
use App\Models\ServiceRequest;
use App\Services\ServiceRequests\ServiceRequestTimeline;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\travel;
use function Pest\Livewire\livewire;

beforeEach(function () {
    seedConfiguration();
    Mail::fake();
});

/** @param  array<string, mixed>  $overrides */
function intensifiedRequest(array $overrides = []): ServiceRequest
{
    return ServiceRequest::factory()->status(ServiceRequestStatus::Intensified)->create([
        'intensified_at' => now(),
        'ddi_requested_docs' => 'Estados financieros 2025 y certificado de existencia',
        ...$overrides,
    ]);
}

it('no recuerda antes de 24 horas y a las 24 horas avisa al cliente', function () {
    $request = intensifiedRequest();

    travel(23)->hours();
    artisan('service-requests:remind-ddi')->assertSuccessful();
    Mail::assertNothingQueued();

    travel(2)->hours();
    artisan('service-requests:remind-ddi')->assertSuccessful();

    Mail::assertQueued(DdiDocumentsReminder::class, fn (DdiDocumentsReminder $mail) => $mail->hasTo($request->user->email)
        && $mail->serviceRequest->is($request));
    expect($request->fresh()?->ddi_reminders_sent)->toBe(1);
});

it('repite cada 24 horas hasta el máximo y se detiene', function () {
    $request = intensifiedRequest();

    foreach (range(1, 5) as $day) {
        travel(25)->hours();
        artisan('service-requests:remind-ddi');
        artisan('service-requests:remind-ddi'); // dos corridas el mismo día no duplican
    }

    Mail::assertQueuedCount(config('compliance.ddi_reminders.max'));
    expect($request->fresh()?->ddi_reminders_sent)->toBe(config('compliance.ddi_reminders.max'));
});

it('no recuerda si el cliente ya cargó los documentos o si no se pidieron documentos', function () {
    intensifiedRequest(['ddi_docs_uploaded_at' => now()]);
    intensifiedRequest(['ddi_requested_docs' => null]);
    ServiceRequest::factory()->status(ServiceRequestStatus::InProcess)->create(['intensified_at' => now()->subDays(3), 'ddi_requested_docs' => 'Algo']);

    travel(30)->hours();
    artisan('service-requests:remind-ddi');

    Mail::assertNothingQueued();
});

it('el correo dice qué falta, que no se puede continuar y lleva a las solicitudes; queda en Historial de solicitudes', function () {
    $request = intensifiedRequest();

    $html = (new DdiDocumentsReminder($request))->render();
    expect($html)->toContain('Estados financieros 2025 y certificado de existencia')
        ->toContain(__('mail.ddi_reminder.blocked'))
        ->toContain('tab=intensified');

    travel(25)->hours();
    artisan('service-requests:remind-ddi');

    $timeline = app(ServiceRequestTimeline::class);
    $title = 'Se le recordó al cliente cargar los documentos pendientes';

    // Se ve en Historial de solicitudes, no en el Seguimiento que ve el cliente (ni el operador en su bandeja).
    expect(collect($timeline->for($request->fresh(), userWithRole('Root'), withHistoryOnly: true))->pluck('title'))->toContain($title)
        ->and(collect($timeline->for($request->fresh(), $request->user))->pluck('title'))->not->toContain($title)
        ->and(collect($timeline->for($request->fresh(), userWithRole('Operador')))->pluck('title'))->not->toContain($title);

    actingAs(userWithRole('Root'));
    livewire(RequestHistory::class)->searchTable((string) $request->identification_number)
        ->mountAction(TestAction::make('timeline')->table($request))
        ->assertMountedActionModalSee($title);
});
