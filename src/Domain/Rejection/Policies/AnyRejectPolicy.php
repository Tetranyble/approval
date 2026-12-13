<?php

namespace Tetranyble\Approval\Domain\Rejection\Policies;

use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\Rejection\RejectionContext;
use Tetranyble\Approval\Domain\Rejection\RejectionPolicy;
use Tetranyble\Approval\Domain\Rejection\RejectionResult;

class AnyRejectPolicy implements RejectionPolicy
{
    public function evaluate(
        RejectionContext $context
    ): RejectionResult {
        foreach ($context->decision->votes as $vote) {
            if ($vote === Vote::REJECT) {
                return RejectionResult::reject(
                    'ANY_REJECT_TRIGGERED'
                );
            }
        }

        return RejectionResult::noBlock();
    }
}
