<?php

namespace Tetranyble\Approval\Domain\Coordination;

class CoordinationPlanner
{
    /**
     * @param  array<string, ApproverCoordinator>  $strategies
     */
    public function __construct(
        private array $strategies
    ) {
        foreach (CoordinationMode::cases() as $mode) {
            if (
                ! isset($this->strategies[$mode->value]) ||
                ! $this->strategies[$mode->value]
                    instanceof ApproverCoordinator
            ) {
                throw new \InvalidArgumentException(
                    "Missing coordination strategy: {$mode->value}"
                );
            }
        }
    }

    public function plan(
        CoordinationMode $mode,
        CoordinationContext $context
    ): CoordinationPlan {
        return $this->strategies[$mode->value]
            ->plan($context);
    }
}
