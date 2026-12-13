<?php

namespace Tetranyble\Approval\Application\Services;

use InvalidArgumentException;

/** Deterministic hashing of JSON-safe business facts; list order is significant. */
class ApprovalSignatureFingerprint
{
    public static function hash(array $data): string
    {
        return hash('sha256', json_encode(
            self::canonicalize($data), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION,
        ));
    }

    private static function canonicalize(mixed $value, int $depth = 0): mixed
    {
        if ($depth > 128) {
            throw new InvalidArgumentException('Signature data nesting exceeds maximum depth');
        }
        if (is_array($value)) {
            if (! array_is_list($value)) {
                foreach (array_keys($value) as $key) {
                    if (! is_string($key)) {
                        throw new InvalidArgumentException('Signature data maps require string keys');
                    }
                }
                ksort($value, SORT_STRING);
            }

            return array_map(static fn ($item) => self::canonicalize($item, $depth + 1), $value);
        }
        if ($value === null || is_scalar($value)) {
            if (is_float($value) && ! is_finite($value)) {
                throw new InvalidArgumentException('Signature data numbers must be finite');
            }

            return $value;
        }

        throw new InvalidArgumentException('Signature data must contain only JSON-safe scalar values and arrays');
    }
}
