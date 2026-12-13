<?php

namespace Tetranyble\Approval\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Application\Services\ApprovalSignatureFingerprint;

class ApprovalSignatureFingerprintTest extends TestCase
{
    public function test_nested_map_order_is_ignored_but_list_order_and_scalar_types_are_preserved(): void
    {
        $first = ['amount' => '500000.00', 'metadata' => ['b' => 2, 'a' => 1], 'items' => ['a', 'b']];
        $second = ['items' => ['a', 'b'], 'metadata' => ['a' => 1, 'b' => 2], 'amount' => '500000.00'];
        self::assertSame(ApprovalSignatureFingerprint::hash($first), ApprovalSignatureFingerprint::hash($second));
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', ApprovalSignatureFingerprint::hash($first));
        $second['items'] = ['b', 'a'];
        self::assertNotSame(ApprovalSignatureFingerprint::hash($first), ApprovalSignatureFingerprint::hash($second));
        self::assertNotSame(ApprovalSignatureFingerprint::hash(['actor' => '0042']), ApprovalSignatureFingerprint::hash(['actor' => 42]));
    }

    public function test_objects_are_rejected_instead_of_implicitly_serialized(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ApprovalSignatureFingerprint::hash(['date' => new \DateTimeImmutable]);
    }
}
