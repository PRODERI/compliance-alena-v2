<?php

use App\Filament\Resources\Assistant\Sections\Pages\ManageSections;
use App\Livewire\AssistantWidget;
use App\Models\Assistant\Conversation;
use App\Models\Assistant\Message;
use App\Models\Assistant\Section;
use App\Services\Assistant\AssistantService;
use Database\Seeders\AssistantSectionSeeder;
use Filament\Forms\Components\Repeater;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;
use function Pest\Livewire\livewire;

beforeEach(function () {
    seedConfiguration();
});

it('el manual inicial trae los videos guía y cada archivo existe', function () {
    $videos = Section::query()->get()->flatMap(fn (Section $section) => $section->videos ?? []);

    expect($videos)->toHaveCount(7)
        ->and($videos->every(fn (array $video) => Section::isVideoPath($video['path'])))->toBeTrue()
        ->and(Section::query()->where('title', 'Pedir una consulta (nueva solicitud)')->sole()->guideVideos())
        ->toHaveKey('02-pedir-debida-diligencia');
});

it('el asistente recibe los marcadores de los videos de las secciones que puede ver y la regla para usarlos', function () {
    Section::create(['title' => 'Solo Root', 'body' => 'Ajustes.', 'permission' => 'root', 'videos' => [['title' => 'Secreto', 'path' => 'videos/guias/07-pedir-ayuda.mp4']]]);

    $client = app(AssistantService::class)->instructionsFor(userWithRole('Standard'));

    expect($client)->toContain('[[video:02-pedir-debida-diligencia]]', '[[video:07-pedir-ayuda]]', __('assistant.prompt.videos_rule'))
        ->and(str_contains($client, 'Secreto'))->toBeFalse();
});

it('sin videos en sus secciones no se le da la regla de los videos', function () {
    Section::query()->update(['videos' => null]);

    expect(str_contains(app(AssistantService::class)->instructionsFor(userWithRole('Standard')), '[[video:'))->toBeFalse();
});

it('el chat convierte el marcador en un reproductor solo si el video es de una sección visible', function () {
    $videos = ['02-pedir-debida-diligencia' => ['title' => 'Pedir una DD', 'url' => 'https://app.test/videos/guias/02-pedir-debida-diligencia.mp4']];

    $html = AssistantWidget::format("Pulsa **Nueva solicitud**.\n\n[[video:02-pedir-debida-diligencia]]\n\n[[video:no-existe]]", $videos);

    expect($html)->toContain('<strong>Nueva solicitud</strong>', '<video', 'src="https://app.test/videos/guias/02-pedir-debida-diligencia.mp4"', 'Video guía: Pedir una DD')
        ->and($html)->not->toContain('[[video:', 'no-existe');
});

it('en el widget el video se ve dentro de la respuesta del asistente', function () {
    $user = userWithRole('Standard');
    actingAs($user);
    $conversation = Conversation::create(['user_id' => $user->id]);
    $conversation->messages()->create(['role' => Message::USER, 'content' => '¿Cómo pido una consulta?']);
    $conversation->messages()->create(['role' => Message::ASSISTANT, 'content' => "Mira este video:\n\n[[video:02-pedir-debida-diligencia]]"]);
    session()->put('assistant.conversation_id', $conversation->id);

    livewire(AssistantWidget::class)
        ->assertSeeHtml('videos/guias/02-pedir-debida-diligencia.mp4')
        ->assertDontSee('[[video:')
        ->call('openTicket');

    expect(session('assistant.ticket_draft.description'))->not->toContain('[[video:');
});

it('la resiembra agrega videos a las secciones sin lista y respeta la que Root dejó vacía', function () {
    $sinLista = Section::query()->where('title', 'Pedir una consulta (nueva solicitud)')->sole();
    $vacia = Section::query()->where('title', 'Soporte: pedir ayuda con un ticket')->sole();
    $sinLista->update(['videos' => null]);
    $vacia->update(['videos' => []]);

    seed(AssistantSectionSeeder::class);

    expect($sinLista->fresh()->guideVideos())->toHaveKey('02-pedir-debida-diligencia')
        ->and($vacia->fresh()->videos)->toBe([]);
});

it('Root asocia videos a una sección solo con archivos de la carpeta de videos guía', function () {
    actingAs(userWithRole('Root'));
    $section = Section::query()->where('title', 'Estadísticas')->sole();
    $undo = Repeater::fake();

    livewire(ManageSections::class)
        ->callTableAction('edit', $section, ['videos' => [['title' => 'Ruta rara', 'path' => '../.env']]])
        ->assertHasTableActionErrors(['videos.0.path']);

    livewire(ManageSections::class)
        ->callTableAction('edit', $section, ['videos' => [['title' => 'Seguir', 'path' => 'videos/guias/03-seguir-solicitudes.mp4']]])
        ->assertHasNoTableActionErrors();

    $undo();

    expect($section->fresh()->guideVideos())->toBe(['03-seguir-solicitudes' => [
        'title' => 'Seguir', 'url' => asset('videos/guias/03-seguir-solicitudes.mp4'), 'poster' => asset('videos/guias/03-seguir-solicitudes.jpg'),
    ]])
        ->and(Section::isVideoPath('videos/guias/../../.env'))->toBeFalse();
});
