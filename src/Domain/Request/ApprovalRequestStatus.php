<?php

namespace Tetranyble\Approval\Domain\Request;

enum ApprovalRequestStatus: string
{
    case IN_PROGRESS = 'IN_PROGRESS';
    case AUTHORIZED = 'AUTHORIZED';
    case REJECTED = 'REJECTED';
    case EXPIRED = 'EXPIRED';
    case RETURNED = 'RETURNED';
    case DEFERRED = 'DEFERRED';
    case CANCELLED = 'CANCELLED';
}
