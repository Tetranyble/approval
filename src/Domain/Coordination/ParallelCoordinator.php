<?php

namespace Tetranyble\Approval\Domain\Coordination;

class ParallelCoordinator implements ApproverCoordinator
{
    public function plan(
        CoordinationContext $context
    ): CoordinationPlan {
        $decided = [];
        $actionable = [];

        foreach ($context->orderedApproverIds as $id) {
            if (array_key_exists($id, $context->votes)) {
                $decided[] = $id;

                continue;
            }

            if ($context->stageIsActive) {
                $actionable[] = $id;
            }
        }

        return new CoordinationPlan(
            $actionable,
            [],
            $decided
        );
    }
}
