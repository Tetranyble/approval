<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Authorization;

use Illuminate\Auth\Access\AuthorizationException;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\Port\Out\ApprovalAccessGuard;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;

/** Host can subclass; all three authorization decisions are mandatory. */
abstract class AbstractApprovalAccessGuard implements ApprovalAccessGuard
{
    /** @param array<string, scalar|null> $context */
    abstract protected function allows(string $actorId, string $workspaceId, string $ability, array $context): bool;

    public function assertCanSubmit(SubmitApproval $command): void
    {
        $this->check($command->actorId, $command->workspaceId, 'approval.submit', [
            'workflow_key' => $command->workflowKey,
            'subject_type' => $command->subjectType,
            'subject_id' => $command->subjectId,
        ]);
    }

    public function assertCanVote(ApprovalRequestIdentity $identity, string $stageKey, string $actorId): void
    {
        $this->check($actorId, $identity->workspaceId, 'approval.vote', [
            'request_id' => $identity->id,
            'workflow_key' => $identity->workflowKey,
            'stage_key' => $stageKey,
        ]);
    }

    public function assertCanCancel(ApprovalRequestIdentity $identity, string $actorId): void
    {
        $this->check($actorId, $identity->workspaceId, 'approval.cancel', [
            'request_id' => $identity->id,
            'workflow_key' => $identity->workflowKey,
        ]);
    }

    /** @param array<string, scalar|null> $context */
    private function check(string $actorId, string $workspaceId, string $ability, array $context): void
    {
        if (trim($actorId) === '' || trim($workspaceId) === '' || ! $this->allows($actorId, $workspaceId, $ability, $context)) {
            throw new AuthorizationException('Approval permission denied');
        }
    }
}
