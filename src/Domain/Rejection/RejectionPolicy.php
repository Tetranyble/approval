<?php

namespace Tetranyble\Approval\Domain\Rejection;

interface RejectionPolicy
{
    public function evaluate(
        RejectionContext $context
    ): RejectionResult;
}
