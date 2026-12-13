<?php

namespace Tetranyble\Approval\Application\Port\Out;

/** Host validates an actor's existence, active status and workspace membership. */
interface ApprovalActorDirectory
{
    public function assertAssignable(string $workspaceId, string $actorId): void;
}
