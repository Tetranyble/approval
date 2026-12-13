<?php

namespace Tetranyble\Approval\Application\Port\Out;

use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;

/** The host must validate active authority to use a designated veto slot. */
interface ApprovalVetoAccessGuard
{
    /** Throw an authorization exception on denial. */
    public function assertCanReview(
        ApprovalRequestIdentity $identity,
        string $stageKey,
        string $actorId,
    ): void;
}
