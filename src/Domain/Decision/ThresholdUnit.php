<?php

namespace Tetranyble\Approval\Domain\Decision;

enum ThresholdUnit: string
{
    case COUNT = 'COUNT';
    case BASIS_POINTS = 'BASIS_POINTS';
}
