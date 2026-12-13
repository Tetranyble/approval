<?php

namespace Tetranyble\Approval\Domain\Rejection\Policies;

use Tetranyble\Approval\Domain\Decision\DecisionStatus;
use Tetranyble\Approval\Domain\Rejection\RejectionContext;
use Tetranyble\Approval\Domain\Rejection\RejectionPolicy;
use Tetranyble\Approval\Domain\Rejection\RejectionResult;

class QuorumImpossiblePolicy implements RejectionPolicy
{
    public function evaluate(
        RejectionContext $context
    ): RejectionResult {
        return $context->decisionStatus
        === DecisionStatus::IMPOSSIBLE
            ? RejectionResult::reject(
                'APPROVAL_REQUIREMENT_UNREACHABLE'
            )
            : RejectionResult::noBlock();
    }
}
