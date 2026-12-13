<?php

namespace Tetranyble\Approval\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Application\Identity\PublicUuid;

class PublicUuidTest extends TestCase
{
    public function test_accepts_canonical_uppercase_ulids(): void
    {
        self::assertTrue(PublicUuid::valid('01ARZ3NDEKTSV4RRFFQ69G5FAV'));
        self::assertTrue(PublicUuid::valid('7ZZZZZZZZZZZZZZZZZZZZZZZZZ'));
        PublicUuid::validate('01ARZ3NDEKTSV4RRFFQ69G5FAV');
    }

    #[DataProvider('invalidUuidProvider')]
    public function test_rejects_noncanonical_or_invalid_ulids(mixed $value): void
    {
        self::assertFalse(PublicUuid::valid($value));
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The uuid must be a canonical uppercase ULID.');
        PublicUuid::validate($value);
    }

    public static function invalidUuidProvider(): iterable
    {
        yield 'null' => [null];
        yield 'integer' => [123];
        yield 'empty' => [''];
        yield 'lowercase' => ['01arz3ndektsv4rrffq69g5fav'];
        yield 'invalid character I' => ['01ARZ3NDEKTSV4RRFFQ69G5FAI'];
        yield 'overflow first character' => ['8ZZZZZZZZZZZZZZZZZZZZZZZZZ'];
        yield 'short ULID' => ['01ARZ3NDEKTSV4RRFFQ69G5FA'];
        yield 'long ULID' => ['01ARZ3NDEKTSV4RRFFQ69G5FAV1'];
        yield 'with spaces' => [' 01ARZ3NDEKTSV4RRFFQ69G5FAV'];
    }
}
