<?php

namespace Tetranyble\Approval\Domain\Rejection\Policies;

use Tetranyble\Approval\Domain\Rejection\CustomRejectionPolicy;
use Tetranyble\Approval\Domain\Rejection\RejectionContext;
use Tetranyble\Approval\Domain\Rejection\RejectionResult;

class FraudFlagPolicy implements CustomRejectionPolicy
{
    public function key(): string
    {
        return 'BLOCK_CONFIRMED_FRAUD';
    }

    public function evaluate(
        RejectionContext $context
    ): RejectionResult {
        return $context->flag('fraudConfirmed')
            ? RejectionResult::reject(
                'CONFIRMED_FRAUD'
            )
            : RejectionResult::noBlock();
    }
}
