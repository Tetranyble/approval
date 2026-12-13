<?php

namespace Tetranyble\Approval\Application\Port\In;

use Tetranyble\Approval\Application\Commands\RequestApprovalRevision;
use Tetranyble\Approval\Application\Commands\ResubmitApproval;
use Tetranyble\Approval\Application\DTO\ApprovalOperationResult;

interface ApprovalRevisionApplication
{
    public function requestRevision(RequestApprovalRevision $command): ApprovalOperationResult;

    public function resubmit(ResubmitApproval $command): ApprovalOperationResult;
}
