<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Authorization;

use Tetranyble\Approval\Application\Port\Out\ApprovalReadAccessGuard;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;

class PermissionBasedApprovalReadAccessGuard extends AbstractPermissionApprovalGuard implements ApprovalReadAccessGuard
{
    public function assertCanList(string $workspaceId, string $actorId): void
    {
        $this->assertAllowed($actorId, $workspaceId, 'approval.list');
    }

    public function assertCanView(ApprovalRequestIdentity $identity, string $actorId): void
    {
        $this->assertAllowed($actorId, $identity->workspaceId, 'approval.view', [
            'request_id' => $identity->id,
            'workflow_key' => $identity->workflowKey,
        ]);
    }

    public function assertCanViewHistory(ApprovalRequestIdentity $identity, string $actorId): void
    {
        $this->assertAllowed($actorId, $identity->workspaceId, 'approval.history.view', [
            'request_id' => $identity->id,
            'workflow_key' => $identity->workflowKey,
        ]);
    }

    public function assertCanViewInbox(string $workspaceId, string $actorId): void
    {
        $this->assertAllowed($actorId, $workspaceId, 'approval.inbox.view');
    }

    public function canViewExceptionTask(
        ApprovalRequestIdentity $identity,
        string $stageKey,
        string $handlerKey,
        string $ruleKey,
        int $ruleVersion,
        string $actorId,
    ): bool {
        return $this->isAllowed($actorId, $identity->workspaceId, 'approval.exception.task.view', [
            'request_id' => $identity->id,
            'stage_key' => $stageKey,
            'handler_key' => $handlerKey,
            'rule_key' => $ruleKey,
            'rule_version' => $ruleVersion,
        ]);
    }
}
