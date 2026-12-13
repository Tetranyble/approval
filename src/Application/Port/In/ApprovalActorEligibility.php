<?php

namespace Tetranyble\Approval\Application\Port\In;

interface ApprovalActorEligibility
{
    /** Advisory check for a direct vote. The command always rechecks under lock. */
    public function canApprove(string $workspaceId, string $requestId, string $stageKey, string $actorId): bool;
}
