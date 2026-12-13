<?php

namespace Tetranyble\Approval\Domain\Authorization;

enum AutomatedOutcome: string
{
    case PASS = 'PASS';
    case FAIL = 'FAIL';
    case REVIEW = 'REVIEW';
}
