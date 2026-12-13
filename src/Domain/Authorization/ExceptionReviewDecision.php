<?php

namespace Tetranyble\Approval\Domain\Authorization;

enum ExceptionReviewDecision: string
{
    case ALLOW = 'ALLOW';
    case DENY = 'DENY';
}
