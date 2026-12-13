<?php

namespace Tetranyble\Approval\Application\Port\Out;

/** No allow-all package implementation; host must authorize every administrative read/write and replay. */
interface ApprovalDelegationAdministrationGuard
{
    public function assertCanManage(
        string $workspaceId,
        string $actorId,
        string $operation,
        ?string $workflowKey = null,
        ?string $principalId = null,
        ?string $delegateId = null,
    ): void;
}
