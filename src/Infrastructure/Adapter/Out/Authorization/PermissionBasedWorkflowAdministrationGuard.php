<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Authorization;

use Tetranyble\Approval\Application\Port\Out\WorkflowAdministrationGuard;

class PermissionBasedWorkflowAdministrationGuard extends AbstractPermissionApprovalGuard implements WorkflowAdministrationGuard
{
    public function assertCanManage(
        string $workspaceId,
        string $actorId,
        string $operation,
        ?string $workflowKey = null,
    ): void {
        $this->assertAllowed($actorId, $workspaceId, 'approval.workflow.manage', [
            'operation' => $operation,
            'workflow_key' => $workflowKey,
        ]);
    }
}
