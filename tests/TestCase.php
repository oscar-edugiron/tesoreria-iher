<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Create the application and refuse to run against a non-test database.
     *
     * The tests rebuild the schema, so they must never touch the main database.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.connections.'.$app['config']->get('database.default'));
        $databaseName = (string) ($connection['database'] ?? '');

        if (! str_ends_with($databaseName, '_test')) {
            throw new RuntimeException("Las pruebas solo pueden ejecutarse en una base de datos que termine en \"_test\"; se recibió \"{$databaseName}\".");
        }

        if (! empty($connection['url'])) {
            throw new RuntimeException('Las pruebas no pueden usar DB_URL, porque podría apuntar a otra base de datos.');
        }

        return $app;
    }
}
