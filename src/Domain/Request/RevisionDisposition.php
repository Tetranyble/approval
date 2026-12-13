<?php

namespace Tetranyble\Approval\Domain\Request;

enum RevisionDisposition: string
{
    case RETURNED = 'RETURNED';
    case DEFERRED = 'DEFERRED';
}
