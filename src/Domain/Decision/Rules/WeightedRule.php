<?php

namespace Tetranyble\Approval\Domain\Decision\Rules;

use Tetranyble\Approval\Domain\Decision\DecisionContext;
use Tetranyble\Approval\Domain\Decision\DecisionRule;
use Tetranyble\Approval\Domain\Decision\DecisionStatus;

class WeightedRule implements DecisionRule
{
    public function __construct(
        private int $requiredWeight,
    ) {
        if ($requiredWeight < 1) {
            throw new \InvalidArgumentException(
                'Required weight must be positive'
            );
        }
    }

    public function evaluate(
        DecisionContext $context
    ): DecisionStatus {
        if ($context->eligibleCount() === 0) {
            return DecisionStatus::IMPOSSIBLE;
        }

        $approved = $context->approvedWeight();
        $pending = $context->pendingWeight();

        if ($approved >= $this->requiredWeight) {
            return DecisionStatus::SATISFIED;
        }

        if ($approved + $pending < $this->requiredWeight) {
            return DecisionStatus::IMPOSSIBLE;
        }

        return DecisionStatus::PENDING;
    }
}
