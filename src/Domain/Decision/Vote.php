<?php

namespace Tetranyble\Approval\Domain\Decision;

enum Vote: string
{
    case APPROVE = 'APPROVE';
    case REJECT = 'REJECT';
    case ABSTAIN = 'ABSTAIN';
}
