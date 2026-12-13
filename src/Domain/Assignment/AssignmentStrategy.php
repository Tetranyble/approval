<?php

namespace Tetranyble\Approval\Domain\Assignment;

enum AssignmentStrategy: string
{
    case USER = 'USER';
    case ROLE = 'ROLE';
    case GROUP = 'GROUP';
    case HIERARCHY = 'HIERARCHY';
    case DYNAMIC = 'DYNAMIC';
    case CONFIGURED = 'CONFIGURED';
}
