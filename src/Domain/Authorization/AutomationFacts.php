<?php

namespace Tetranyble\Approval\Domain\Authorization;

class AutomationFacts
{
    /**
     * @param  array<string, int|string|bool>  $values
     */
    public function __construct(
        private array $values
    ) {
        foreach ($values as $key => $value) {
            if (
                ! is_string($key) ||
                trim($key) === '' ||
                (
                    ! is_int($value) &&
                    ! is_string($value) &&
                    ! is_bool($value)
                )
            ) {
                throw new \InvalidArgumentException(
                    'Invalid automation fact'
                );
            }
        }
    }

    /** @return array<string, int|string|bool> */
    public function all(): array
    {
        return $this->values;
    }

    public function integer(string $key): int
    {
        $value = $this->values[$key] ?? null;

        if (! is_int($value)) {
            throw new \InvalidArgumentException(
                "Missing or invalid integer fact: {$key}"
            );
        }

        return $value;
    }

    public function string(string $key): string
    {
        $value = $this->values[$key] ?? null;

        if (! is_string($value)) {
            throw new \InvalidArgumentException(
                "Missing or invalid string fact: {$key}"
            );
        }

        return $value;
    }

    public function boolean(string $key): bool
    {
        $value = $this->values[$key] ?? null;

        if (! is_bool($value)) {
            throw new \InvalidArgumentException(
                "Missing or invalid boolean fact: {$key}"
            );
        }

        return $value;
    }
}
