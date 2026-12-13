<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

class Utc
{
    public static function toDb(DateTimeInterface $value): string
    {
        return DateTimeImmutable::createFromInterface($value)
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s.u');
    }

    public static function fromDb(?string $value): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        if ($value === '') {
            throw new InvalidArgumentException('Stored timestamp is blank');
        }

        // All application adapters persist naive DATETIME values as UTC.
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}
