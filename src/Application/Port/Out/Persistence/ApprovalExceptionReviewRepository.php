<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

use DateTimeImmutable;
use Tetranyble\Approval\Application\DTO\ExceptionReviewTask;
use Tetranyble\Approval\Domain\Request\ApprovalExceptionReview;

/** All writes require the parent ApprovalRequest to be locked in the same transaction. */
interface ApprovalExceptionReviewRepository
{
    public function findForStage(string $workspaceId, string $requestId, string $stageKey): ?ExceptionReviewTask;

    /**
     * Advisory list of pending, active-stage tasks for a registered handler.
     * The calling application must enforce inbox visibility and reviewer RBAC.
     *
     * @return list<ExceptionReviewTask>
     */
    public function pendingForHandler(string $workspaceId, string $handlerKey, int $limit = 50): array;

    /** Insert task once; repeated identical requirements are a no-op. */
    public function ensurePending(ExceptionReviewTask $task): bool;

    /** CAS PENDING -> ALLOW/DENY; immutable thereafter. */
    public function complete(string $workspaceId, string $requestId, ApprovalExceptionReview $review): void;

    /** Cancel PENDING tasks for stages that have left ACTIVE. */
    public function cancelInactive(string $workspaceId, string $requestId, array $activeStageKeys, DateTimeImmutable $at): void;
}
