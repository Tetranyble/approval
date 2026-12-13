<?php

namespace Tetranyble\Approval\Application\Port\Out;

/** No package default. The host decides who may govern workflows. */
interface WorkflowAdministrationGuard
{
    /** Must throw on denial; invoked before reads as well as writes. */
    public function assertCanManage(
        string $workspaceId,
        string $actorId,
        string $operation,
        ?string $workflowKey = null,
    ): void;
}
