<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Authorization;

use Tetranyble\Approval\Application\Port\Out\ApprovalVetoAccessGuard;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;

class PermissionBasedApprovalVetoAccessGuard extends AbstractPermissionApprovalGuard implements ApprovalVetoAccessGuard
{
    public function assertCanReview(ApprovalRequestIdentity $identity, string $stageKey, string $actorId): void
    {
        $this->assertAllowed($actorId, $identity->workspaceId, 'approval.veto.review', [
            'request_id' => $identity->id,
            'stage_key' => $stageKey,
            'workflow_key' => $identity->workflowKey,
        ]);
    }
}
