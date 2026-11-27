<?php

namespace Tests\Support;

use App\Models\Company;
use App\Models\Support\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Base de las pruebas del módulo de soporte portadas de v1. SQLite en memoria (TestCase bloquea cualquier
 * otra base). Como en v1: migraciones por prueba, sin transacción envolvente (los avisos se envían después
 * del commit) y llaves foráneas desactivadas (hay pruebas de tickets y agentes huérfanos).
 */
abstract class SupportTestCase extends TestCase
{
    use DatabaseMigrations;

    /** Categoría base disponible en todas las pruebas. */
    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'array', 'queue.default' => 'sync', 'mail.default' => 'array']);
        Schema::disableForeignKeyConstraints();
        Cache::flush();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->category = Category::create([
            'name' => 'Error en la plataforma',
            'active' => true,
            'first_response_hours' => 4,
            'form_fields' => [
                ['key' => 'screen', 'label' => 'Pantalla', 'type' => 'text', 'required' => true],
            ],
        ]);
    }

    /** v1 podía correr estas pruebas en MySQL; en v2 siempre es SQLite en memoria. */
    protected function usingMysql(): bool
    {
        return false;
    }

    /** @param  array<string, mixed>  $attrs */
    protected function makeUser(array $attrs = []): User
    {
        if (array_key_exists('status', $attrs)) {
            $attrs['is_active'] = (bool) $attrs['status'];
            unset($attrs['status']);
        }

        $attrs['company_id'] ??= Company::factory()->create()->id;

        return User::factory()->create($attrs);
    }

    /**
     * Da permisos directos (creándolos si no existen) y devuelve el usuario fresco.
     *
     * @param  list<string>  $names
     */
    protected function withPermissions(User $user, array $names): User
    {
        foreach ($names as $name) {
            $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh() ?? $user;
    }
}
