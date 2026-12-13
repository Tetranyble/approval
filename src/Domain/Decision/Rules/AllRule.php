<?php

namespace Tetranyble\Approval\Domain\Decision\Rules;

use Tetranyble\Approval\Domain\Decision\DecisionContext;
use Tetranyble\Approval\Domain\Decision\DecisionRule;
use Tetranyble\Approval\Domain\Decision\DecisionStatus;

class AllRule implements DecisionRule
{
    public function evaluate(
        DecisionContext $context
    ): DecisionStatus {
        if ($context->eligibleCount() === 0) {
            return DecisionStatus::IMPOSSIBLE;
        }

        return (new ThresholdRule(
            $context->eligibleCount()
        ))->evaluate($context);
    }
}
