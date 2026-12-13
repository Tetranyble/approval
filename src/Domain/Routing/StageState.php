<?php

namespace Tetranyble\Approval\Domain\Routing;

enum StageState: string
{
    case WAITING = 'WAITING';
    case ACTIVE = 'ACTIVE';
    case APPROVED = 'APPROVED';
    case REJECTED = 'REJECTED';
    case SKIPPED = 'SKIPPED';
    case BLOCKED = 'BLOCKED';
    case EXPIRED = 'EXPIRED';
}
