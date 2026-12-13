<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Authorization;

use Tetranyble\Approval\Application\Port\Out\ApprovalDelegationAdministrationGuard;

class PermissionBasedDelegationAdministrationGuard extends AbstractPermissionApprovalGuard implements ApprovalDelegationAdministrationGuard
{
    public function assertCanManage(
        string $workspaceId,
        string $actorId,
        string $operation,
        ?string $workflowKey = null,
        ?string $principalId = null,
        ?string $delegateId = null,
    ): void {
        $this->assertAllowed($actorId, $workspaceId, 'approval.delegation.manage', [
            'operation' => $operation,
            'workflow_key' => $workflowKey,
            'principal_id' => $principalId,
            'delegate_id' => $delegateId,
        ]);
    }
}
