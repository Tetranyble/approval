<?php

namespace Tetranyble\Approval\Domain\Timeout;

enum TimeoutActionType: string
{
    case REMIND = 'REMIND';
    case ESCALATE = 'ESCALATE';
    case EXPIRE = 'EXPIRE';
}
