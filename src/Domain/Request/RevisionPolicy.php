<?php

namespace Tetranyble\Approval\Domain\Request;

enum RevisionPolicy: string
{
    case DISABLED = 'DISABLED';
    case RESET = 'RESET';
    case PRESERVE_UNCHANGED = 'PRESERVE_UNCHANGED';
}
