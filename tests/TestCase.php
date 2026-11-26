<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Las pruebas reconstruyen la base (RefreshDatabase). Solo se permite SQLite en memoria
     * o una base cuyo nombre termine en "_test", para no borrar nunca datos reales.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$connection}.database");

        $isolated = $database === ':memory:' || str_ends_with($database, '_test');

        if (! $isolated) {
            throw new RuntimeException("Las pruebas no pueden usar la base [{$database}]. Usa SQLite en memoria o una base terminada en _test.");
        }

        return $app;
    }
}
