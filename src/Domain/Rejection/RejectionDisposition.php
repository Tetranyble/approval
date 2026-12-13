<?php

namespace Tetranyble\Approval\Domain\Rejection;

enum RejectionDisposition: string
{
    case NO_BLOCK = 'NO_BLOCK';
    case HOLD = 'HOLD';
    case REJECT = 'REJECT';
}
