<?php

namespace Tetranyble\Approval\Domain\Rejection;

enum VetoReview: string
{
    case CLEARED = 'CLEARED';
    case VETOED = 'VETOED';
}
