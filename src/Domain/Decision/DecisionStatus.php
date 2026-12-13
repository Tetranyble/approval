<?php

namespace Tetranyble\Approval\Domain\Decision;

enum DecisionStatus: string
{
    case SATISFIED = 'SATISFIED';
    case PENDING = 'PENDING';
    case IMPOSSIBLE = 'IMPOSSIBLE';
}
