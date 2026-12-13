<?php

namespace Tetranyble\Approval\Domain\Decision\Rules;

use Tetranyble\Approval\Domain\Decision\DecisionContext;
use Tetranyble\Approval\Domain\Decision\DecisionRule;
use Tetranyble\Approval\Domain\Decision\DecisionStatus;

class AnyOneRule implements DecisionRule
{
    public function evaluate(
        DecisionContext $context
    ): DecisionStatus {
        return (new ThresholdRule(1))
            ->evaluate($context);
    }
}
