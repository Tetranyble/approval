<?php

namespace Tetranyble\Approval\Domain\Routing;

class FlagCondition implements ActivationCondition
{
    public function __construct(
        private string $flag,
        private bool $expected = true,
    ) {
        if (trim($flag) === '') {
            throw new \InvalidArgumentException(
                'Condition flag is required'
            );
        }
    }

    public function matches(
        RoutingFacts $facts
    ): bool {
        return $facts->flag($this->flag)
            === $this->expected;
    }
}
