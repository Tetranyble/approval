<?php

namespace Tetranyble\Approval\Application\Port\Out;

use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;

/** The host application must implement every read-side authorization rule. */
interface ApprovalReadAccessGuard
{
    public function assertCanList(string $workspaceId, string $actorId): void;

    public function assertCanView(ApprovalRequestIdentity $identity, string $actorId): void;

    public function assertCanViewHistory(ApprovalRequestIdentity $identity, string $actorId): void;

    public function assertCanViewInbox(string $workspaceId, string $actorId): void;

    /** Used only to select eligible pending tasks, never to authorize the write command. */
    public function canViewExceptionTask(
        ApprovalRequestIdentity $identity,
        string $stageKey,
        string $handlerKey,
        string $ruleKey,
        int $ruleVersion,
        string $actorId,
    ): bool;
}
