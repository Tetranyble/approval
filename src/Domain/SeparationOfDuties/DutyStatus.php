<?php

namespace Tetranyble\Approval\Domain\SeparationOfDuties;

enum DutyStatus: string
{
    case SATISFIED = 'SATISFIED';
    case PENDING = 'PENDING';
    case VIOLATED = 'VIOLATED';
}
