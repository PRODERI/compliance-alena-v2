<?php

use App\Filament\Resources\ClientDataViews\ClientDataViewResource;
use App\Filament\Resources\ClientDataViews\Pages\ManageClientDataViews;
use App\Models\ClientDataView;
use App\Models\Company;
use App\Services\ClientViews\ClientViewQuery;
use Illuminate\Support\Facades\Artisan;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Livewire\livewire;

beforeEach(fn () => seedConfiguration());

it('solo Root administra las vistas por cliente', function () {
    actingAs(userWithRole('Admin'));
    get(ClientDataViewResource::getUrl())->assertForbidden();

    actingAs(userWithRole('soporte_administrativo'));
    get(ClientDataViewResource::getUrl())->assertForbidden();

    actingAs(userWithRole('Root'));
    get(ClientDataViewResource::getUrl())->assertOk();
});

it('valida el nombre de la vista para que no se pueda inyectar SQL', function () {
    actingAs(userWithRole('Root'));
    $company = Company::factory()->create();

    livewire(ManageClientDataViews::class)
        ->callAction('create', data: ['view_name' => 'view_x`; DROP TABLE users; --', 'company_id' => $company->id])
        ->assertHasActionErrors(['view_name' => 'regex']);

    livewire(ManageClientDataViews::class)
        ->callAction('create', data: ['view_name' => 'view_service_cliente', 'company_id' => $company->id, 'notes' => 'Lo lee su ERP'])
        ->assertHasNoActionErrors();

    expect(ClientDataView::query()->sole()->company_id)->toBe($company->id);
});

it('el SELECT rechaza IDs de empresa que no son UUID', function () {
    expect(fn () => (new ClientViewQuery(app('db')->connection()))->select("x' OR '1'='1"))
        ->toThrow(InvalidArgumentException::class);
});

it('fuera de MySQL el comando no hace nada y lo dice', function () {
    ClientDataView::factory()->create();

    expect(Artisan::call('client-views:sync'))->toBe(0)
        ->and(Artisan::output())->toContain('solo se crean en MySQL');
});
