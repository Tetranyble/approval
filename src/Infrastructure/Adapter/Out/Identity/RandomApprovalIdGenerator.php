<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Identity;

use Tetranyble\Approval\Application\Port\Out\ApprovalIdGenerator;

class RandomApprovalIdGenerator implements ApprovalIdGenerator
{
    public function nextRequestId(): string
    {
        return 'apr_'.bin2hex(random_bytes(16));
    }

    public function nextDecisionId(): string
    {
        return 'dec_'.bin2hex(random_bytes(16));
    }
}
