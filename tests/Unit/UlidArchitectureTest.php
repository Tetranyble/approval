<?php

namespace Tetranyble\Approval\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Application\Identity\PublicUuid;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class UlidArchitectureTest extends TestCase
{
    public function test_public_ulid_validation_is_framework_independent(): void
    {
        self::assertSame(
            'Tetranyble\\Approval\\Application\\Identity',
            (new \ReflectionClass(PublicUuid::class))->getNamespaceName(),
        );

        $source = file_get_contents((new \ReflectionClass(PublicUuid::class))->getFileName());
        self::assertIsString($source);
        self::assertStringNotContainsString('Illuminate\\', $source);
        self::assertStringNotContainsString('Infrastructure\\', $source);
    }

    public function test_eloquent_trait_is_an_outbound_persistence_adapter_concern(): void
    {
        self::assertSame(
            'Tetranyble\\Approval\\Infrastructure\\Adapter\\Out\\Persistence\\Concerns',
            (new \ReflectionClass(Uuidable::class))->getNamespaceName(),
        );

        $source = file_get_contents((new \ReflectionClass(Uuidable::class))->getFileName());
        self::assertIsString($source);
        self::assertStringContainsString('Application\\Identity\\PublicUuid', $source);
        self::assertStringContainsString('Illuminate\\Database\\Eloquent\\Model', $source);
    }
}
