<?php

namespace Tetranyble\Approval\Domain\Authorization;

enum AuthorizationOutcome: string
{
    case SATISFIED = 'SATISFIED';
    case PENDING = 'PENDING';
    case DENIED = 'DENIED';
    case REVIEW_REQUIRED = 'REVIEW_REQUIRED';
    case POLICY_VIOLATION = 'POLICY_VIOLATION';
}
