<?php

namespace Tetranyble\Approval\Application\Configuration;

use InvalidArgumentException;

class ConfigInput
{
    public static function object(
        mixed $value,
        string $path
    ): array {
        if (
            ! is_array($value) ||
            ($value !== [] && array_is_list($value))
        ) {
            throw new InvalidArgumentException(
                "{$path}: expected object"
            );
        }

        return $value;
    }

    public static function list(
        mixed $value,
        string $path
    ): array {
        if (! is_array($value) || ! array_is_list($value)) {
            throw new InvalidArgumentException(
                "{$path}: expected list"
            );
        }

        return $value;
    }

    public static function fields(
        array $value,
        array $required,
        array $optional,
        string $path
    ): void {
        foreach ($required as $name) {
            if (! array_key_exists($name, $value)) {
                throw new InvalidArgumentException(
                    "{$path}.{$name}: required"
                );
            }
        }

        foreach (array_keys($value) as $name) {
            if (! in_array(
                $name,
                [...$required, ...$optional],
                true
            )) {
                throw new InvalidArgumentException(
                    "{$path}.{$name}: unknown field"
                );
            }
        }
    }

    public static function text(
        mixed $value,
        string $path
    ): string {
        if (! is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException(
                "{$path}: expected nonempty string"
            );
        }

        return $value;
    }

    public static function identifier(
        mixed $value,
        string $path
    ): string {
        $value = self::text($value, $path);

        if (! preg_match(
            '/^[A-Za-z][A-Za-z0-9_-]{0,79}$/D',
            $value
        )) {
            throw new InvalidArgumentException(
                "{$path}: invalid identifier"
            );
        }

        return $value;
    }

    public static function integer(
        mixed $value,
        string $path,
        int $min = 1,
        int $max = PHP_INT_MAX
    ): int {
        if (
            ! is_int($value) ||
            $value < $min ||
            $value > $max
        ) {
            throw new InvalidArgumentException(
                "{$path}: integer outside {$min}..{$max}"
            );
        }

        return $value;
    }

    public static function boolean(
        mixed $value,
        string $path
    ): bool {
        if (! is_bool($value)) {
            throw new InvalidArgumentException(
                "{$path}: expected Boolean"
            );
        }

        return $value;
    }

    public static function enumeration(
        string $class,
        mixed $value,
        string $path
    ): object {
        if (
            ! is_string($value) ||
            ($member = $class::tryFrom($value)) === null
        ) {
            throw new InvalidArgumentException(
                "{$path}: unsupported enum value"
            );
        }

        return $member;
    }
}
