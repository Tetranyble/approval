<?php

namespace Tetranyble\Approval\Domain\Decision;

enum CompositeOperator: string
{
    case ALL_OF = 'ALL_OF';
    case ANY_OF = 'ANY_OF';
}
