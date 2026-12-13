<?php

namespace Tetranyble\Approval\Tests\Integration;

use DomainException;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\Port\Out\ApprovalAccessGuard;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;

class ApplicationTestAccessGuard implements ApprovalAccessGuard
{
    public function assertCanSubmit(SubmitApproval $command): void
    {
        if ($command->actorId !== 'requester') {
            throw new DomainException('Unauthenticated submitter');
        }
    }

    public function assertCanVote(ApprovalRequestIdentity $identity, string $stageKey, string $actorId): void
    {
        if (! in_array($actorId, ['alice', 'bob'], true)) {
            throw new DomainException('Vote permission denied');
        }
    }

    public function assertCanCancel(ApprovalRequestIdentity $identity, string $actorId): void
    {
        if ($actorId !== $identity->requesterId) {
            throw new DomainException('Cancel permission denied');
        }
    }
}
