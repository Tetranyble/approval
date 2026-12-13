<?php

namespace Tetranyble\Approval\Domain\Delegation;

enum DelegationMode: string
{
    case DISABLED = 'DISABLED';
    case EXPLICIT = 'EXPLICIT';
    case AUTHORIZED_SUBSTITUTE = 'AUTHORIZED_SUBSTITUTE';
}
