<?php

namespace Tetranyble\Approval\Application\Port\Out;

use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;

interface ApprovalAccessGuard
{
    /** Throw an authorization exception on denial. */
    public function assertCanSubmit(SubmitApproval $command): void;

    public function assertCanVote(ApprovalRequestIdentity $identity, string $stageKey, string $actorId): void;

    public function assertCanCancel(ApprovalRequestIdentity $identity, string $actorId): void;
}
