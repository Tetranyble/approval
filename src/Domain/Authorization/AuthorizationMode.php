<?php

namespace Tetranyble\Approval\Domain\Authorization;

enum AuthorizationMode: string
{
    case MANUAL = 'MANUAL';
    case RULE_BASED = 'RULE_BASED';
    case HYBRID = 'HYBRID';
}
