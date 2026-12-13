<?php

namespace Tetranyble\Approval\Domain\Decision;

interface DecisionRule
{
    public function evaluate(
        DecisionContext $context
    ): DecisionStatus;
}
