<?php

namespace Tetranyble\Approval\Domain\Routing;

class RoutingFacts
{
    /** @param array<string, bool> $flags */
    public function __construct(
        private array $flags
    ) {
        foreach ($flags as $name => $value) {
            if (
                ! is_string($name) ||
                trim($name) === '' ||
                ! is_bool($value)
            ) {
                throw new \InvalidArgumentException(
                    'Invalid routing flag'
                );
            }
        }
    }

    public function flag(string $name): bool
    {
        if (! array_key_exists($name, $this->flags)) {
            throw new \InvalidArgumentException(
                "Missing trusted routing fact: {$name}"
            );
        }

        return $this->flags[$name];
    }

    /** @return array<string, bool> */
    public function all(): array
    {
        return $this->flags;
    }
}
