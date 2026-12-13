<?php

namespace Tetranyble\Approval\Domain\Decision;

enum DecisionStrategy: string
{
    case ANY_ONE = 'ANY_ONE';
    case ALL = 'ALL';
    case THRESHOLD = 'THRESHOLD';
    case WEIGHTED = 'WEIGHTED';
    case COMPOSITE = 'COMPOSITE';
}
