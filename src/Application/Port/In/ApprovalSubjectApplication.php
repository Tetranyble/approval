<?php

namespace Tetranyble\Approval\Application\Port\In;

use Tetranyble\Approval\Application\DTO\ApprovalOperationResult;

/** Subject-oriented commands; actor identity must come from a trusted host context. */
interface ApprovalSubjectApplication
{
    public function resubmit(ApprovalSubject $subject, string $actorId, string $commandKey): ApprovalOperationResult;
}
