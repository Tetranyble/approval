<?php

namespace Tetranyble\Approval\Application\Port\In;

use Tetranyble\Approval\Application\Commands\CancelApproval;
use Tetranyble\Approval\Application\Commands\CastApprovalDecision;
use Tetranyble\Approval\Application\Commands\RecordApprovalExceptionReview;
use Tetranyble\Approval\Application\Commands\RecordApprovalVeto;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\DTO\ApprovalOperationResult;

/** Public application boundary for host modules. */
interface ApprovalApplication
{
    public function submit(SubmitApproval $command): ApprovalOperationResult;

    public function castDecision(CastApprovalDecision $command): ApprovalOperationResult;

    public function cancel(CancelApproval $command): ApprovalOperationResult;

    public function recordExceptionReview(RecordApprovalExceptionReview $command): ApprovalOperationResult;

    public function recordVetoReview(RecordApprovalVeto $command): ApprovalOperationResult;

    public function expireDue(string $workspaceId, string $requestId): ApprovalOperationResult;
}
