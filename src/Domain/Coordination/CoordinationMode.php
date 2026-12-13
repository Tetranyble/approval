<?php

namespace Tetranyble\Approval\Domain\Coordination;

enum CoordinationMode: string
{
    case SEQUENTIAL = 'SEQUENTIAL';
    case PARALLEL = 'PARALLEL';
}
