<?php

namespace Tetranyble\Approval\Domain\Coordination;

interface ApproverCoordinator
{
    public function plan(
        CoordinationContext $context
    ): CoordinationPlan;
}
