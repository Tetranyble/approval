<?php

namespace Tetranyble\Approval\Application\Identity;

use InvalidArgumentException;

/** The host chooses a stable string representation; no UUID or numeric format is imposed. */
class HostReference
{
    public static function normalize(mixed $reference): string
    {
        if (! is_string($reference) && ! is_int($reference)) {
            throw new InvalidArgumentException('Host reference must be a string or integer');
        }
        $value = (string) $reference;
        if (trim($value) === '' || strlen($value) > 100 || str_contains($value, "\0")) {
            throw new InvalidArgumentException('Host reference must contain 1 to 100 bytes');
        }

        return $value;
    }

    public static function workspace(mixed $reference): string
    {
        if (! is_string($reference) && ! is_int($reference)) {
            throw new InvalidArgumentException('Workspace reference must be a string or integer');
        }
        $value = (string) $reference;
        if (trim($value) === '' || strlen($value) > 191 || str_contains($value, "\0")) {
            throw new InvalidArgumentException('Invalid workspace reference');
        }

        return $value;
    }
}
