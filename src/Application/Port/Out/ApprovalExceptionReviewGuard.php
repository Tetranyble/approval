<?php

namespace Tetranyble\Approval\Application\Port\Out;

use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;

/** Host-supplied, fail-closed authorization against the registered review handler. */
interface ApprovalExceptionReviewGuard
{
    public function assertCanReview(
        ApprovalRequestIdentity $identity,
        string $stageKey,
        string $handlerKey,
        string $ruleKey,
        int $ruleVersion,
        string $actorId,
    ): void;
}
