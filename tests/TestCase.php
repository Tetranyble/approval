<?php

namespace Tetranyble\Approval\Tests;

use Orchestra\Testbench\TestCase as OrchestraTestCase;
use Tetranyble\Approval\Infrastructure\Providers\ApprovalServiceProvider;

abstract class TestCase extends OrchestraTestCase
{
    protected function getPackageProviders($app): array
    {
        return [ApprovalServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $driver = (string) env('APPROVAL_TEST_DB_CONNECTION', 'sqlite');
        $database = (string) env('APPROVAL_TEST_DB_DATABASE', ':memory:');

        if ($driver === 'sqlite') {
            if ($database !== ':memory:') {
                throw new \RuntimeException('Package SQLite tests require an in-memory database.');
            }
        } elseif (
            ! in_array($driver, ['mysql', 'pgsql'], true) ||
            ! filter_var(env('APPROVAL_TEST_ALLOW_EXTERNAL_DB', false), FILTER_VALIDATE_BOOLEAN) ||
            ! preg_match('/^[a-zA-Z0-9_]+_(test|testing)$/D', $database)
        ) {
            throw new \RuntimeException('External tests require explicit opt-in and a disposable *_test or *_testing database.');
        }

        $app['config']->set('app.timezone', 'UTC');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => $driver,
            'database' => $database,
            'host' => env('APPROVAL_TEST_DB_HOST', '127.0.0.1'),
            'port' => env('APPROVAL_TEST_DB_PORT', $driver === 'pgsql' ? 5432 : 3306),
            'username' => env('APPROVAL_TEST_DB_USERNAME', ''),
            'password' => env('APPROVAL_TEST_DB_PASSWORD', ''),
            'charset' => $driver === 'mysql' ? 'utf8mb4' : 'utf8',
            'collation' => $driver === 'mysql' ? 'utf8mb4_unicode_ci' : null,
            'prefix' => '',
            'foreign_key_constraints' => true,
            'strict' => true,
            'search_path' => 'public',
        ]);
        $app['config']->set('approval.persistence_connection', null);
    }
}
