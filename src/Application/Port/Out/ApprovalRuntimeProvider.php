<?php

namespace Tetranyble\Approval\Application\Port\Out;

use DateTimeImmutable;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\DTO\StageData;
use Tetranyble\Approval\Application\DTO\SubmissionData;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;

interface ApprovalRuntimeProvider
{
    /** Must derive facts from authoritative business data, not client-supplied values. */
    public function submission(SubmitApproval $command, DateTimeImmutable $at): SubmissionData;

    /** Must return a trusted organization directory and subject facts at the chosen instant. */
    public function stage(ApprovalRequestIdentity $identity, string $stageKey, DateTimeImmutable $at): StageData;
}
