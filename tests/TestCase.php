<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $connection = $app->make('db')->connection();
        $database = $connection->getDatabaseName();

        if ($connection->getDriverName() === 'sqlite' && $database === ':memory:') {
            return $app;
        }

        if ($connection->getDriverName() === 'pgsql'
            && $database === getenv('TEST_POSTGRES_DATABASE')
            && preg_match('/\A[a-z0-9_]+_test(?:_[a-z0-9]+)?\z/', $database)) {
            return $app;
        }

        throw new RuntimeException('Tests require in-memory SQLite or an explicitly selected PostgreSQL test database.');
    }
}
