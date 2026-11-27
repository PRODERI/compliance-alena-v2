<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('redirige al invitado al inicio de sesión', function () {
    get('/')->assertRedirect('/login');
});

it('muestra el inicio de sesión en español con la marca de Alena', function () {
    get('/login')
        ->assertOk()
        ->assertSee('Alena Compliance')
        ->assertSee('Correo electrónico');
});

it('niega el panel a un usuario autenticado hasta que existan roles y permisos (P2)', function () {
    actingAs(User::factory()->create())
        ->get('/')
        ->assertForbidden();
});

it('corre las pruebas en una base aislada', function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
});
