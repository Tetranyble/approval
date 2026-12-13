<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Authorization;

use Tetranyble\Approval\Application\Port\Out\ApprovalExceptionReviewGuard;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;

class PermissionBasedApprovalExceptionReviewGuard extends AbstractPermissionApprovalGuard implements ApprovalExceptionReviewGuard
{
    public function assertCanReview(
        ApprovalRequestIdentity $identity,
        string $stageKey,
        string $handlerKey,
        string $ruleKey,
        int $ruleVersion,
        string $actorId,
    ): void {
        $this->assertAllowed($actorId, $identity->workspaceId, 'approval.exception.review', [
            'request_id' => $identity->id,
            'stage_key' => $stageKey,
            'handler_key' => $handlerKey,
            'rule_key' => $ruleKey,
            'rule_version' => $ruleVersion,
        ]);
    }
}
