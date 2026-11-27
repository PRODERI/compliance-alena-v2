<?php

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

use function Pest\Laravel\seed;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/** Configuración inicial: roles y permisos, catálogos y tipos de contraparte. */
function seedConfiguration(): void
{
    seed(DatabaseSeeder::class);
}

function role(string $name): Role
{
    return Role::query()->where('name', $name)->firstOrFail();
}

/** Usuario activo con el rol dado (de la configuración inicial). */
function userWithRole(string $role, ?Company $company = null): User
{
    $factory = User::factory()->withRole($role);

    return ($company ? $factory->for($company) : $factory)->create();
}
