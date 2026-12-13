<?php

namespace Tetranyble\Approval\Domain\Coordination;

class SequentialCoordinator implements ApproverCoordinator
{
    public function plan(
        CoordinationContext $context
    ): CoordinationPlan {
        $decided = [];
        $actionable = [];
        $queued = [];

        foreach ($context->orderedApproverIds as $id) {
            // A person who already decided cannot
            // receive another actionable turn.
            if (array_key_exists($id, $context->votes)) {
                $decided[] = $id;

                continue;
            }

            // No approver may act on an inactive stage.
            if (! $context->stageIsActive) {
                continue;
            }

            // First undecided approver is actionable.
            if ($actionable === []) {
                $actionable[] = $id;
            } else {
                // Everyone else remains queued.
                $queued[] = $id;
            }
        }

        return new CoordinationPlan(
            $actionable,
            $queued,
            $decided
        );
    }
}
