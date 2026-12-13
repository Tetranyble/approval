<?php

namespace Tetranyble\Approval\Domain\Rejection;

enum RejectionPolicyType: string
{
    case ANY_REJECT = 'ANY_REJECT';
    case QUORUM_IMPOSSIBLE = 'QUORUM_IMPOSSIBLE';
    case VETO = 'VETO';
    case CUSTOM = 'CUSTOM';
}
