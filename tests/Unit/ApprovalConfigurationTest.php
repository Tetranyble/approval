<?php

namespace Tetranyble\Approval\Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class ApprovalConfigurationTest extends TestCase
{
    public function test_all_package_environment_keys_are_declared_in_configuration_and_example(): void
    {
        $root = dirname(__DIR__, 2);
        $configuration = file_get_contents($root.'/config/approval.php');
        $example = file_get_contents($root.'/.env.example');

        self::assertIsString($configuration);
        self::assertIsString($example);

        $usedEnvironmentKeys = [];

        foreach (['src', 'tests', 'config'] as $directory) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS)
            );

            foreach ($files as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $source = file_get_contents($file->getPathname());
                self::assertIsString($source);

                preg_match_all('/\benv\(\s*[\'\"](APPROVAL_[A-Z0-9_]+)[\'\"]/', $source, $matches);

                foreach ($matches[1] as $key) {
                    $usedEnvironmentKeys[$key] = true;
                }
            }
        }

        self::assertNotEmpty($usedEnvironmentKeys);

        foreach (array_keys($usedEnvironmentKeys) as $key) {
            self::assertStringContainsString("env('{$key}'", $configuration, $key.' missing from config/approval.php');
            self::assertStringContainsString($key, $example, $key.' missing from .env.example');
        }
    }

    public function test_runtime_and_test_configuration_have_explicit_sections(): void
    {
        $configuration = require dirname(__DIR__, 2).'/config/approval.php';

        self::assertArrayHasKey('persistence_connection', $configuration);
        self::assertArrayHasKey('http', $configuration);
        self::assertArrayHasKey('catalog', $configuration);
        self::assertIsBool($configuration['catalog']['enabled']);
        self::assertIsArray($configuration['catalog']['workspaces']);
        self::assertIsString($configuration['catalog']['actor_id']);
        self::assertArrayHasKey('testing', $configuration);

        self::assertIsArray($configuration['http']['middleware']);
        self::assertNotEmpty($configuration['http']['middleware']);

        foreach ([
            'general_outbox_max_attempts',
            'general_outbox_retry_seconds',
            'general_outbox_lease_seconds',
            'business_execution_max_attempts',
            'business_execution_retry_seconds',
            'business_execution_lease_seconds',
            'timeout_delivery_max_attempts',
            'timeout_retry_seconds',
            'timeout_lease_seconds',
        ] as $key) {
            self::assertArrayHasKey($key, $configuration);
            self::assertIsInt($configuration[$key]);
        }

        foreach ([
            'allow_external_db',
            'connection',
            'database',
            'host',
            'port',
            'username',
            'password',
        ] as $key) {
            self::assertArrayHasKey($key, $configuration['testing']);
        }
    }
}
