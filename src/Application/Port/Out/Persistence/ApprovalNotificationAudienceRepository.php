<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

/** Trusted post-commit notification projection. Never used for authorization. */
interface ApprovalNotificationAudienceRepository
{
    public function requesterId(string $workspaceId, string $requestId): ?string;

    /** @return list<string> Currently actionable frozen principals, respecting coordination and vote history. */
    public function actionablePrincipals(
        string $workspaceId,
        string $requestId,
        string $stageKey,
        string $triggerEventType,
    ): array;

    /** @return list<string> Designated veto reviewers who have not reviewed an active stage. */
    public function pendingVetoReviewers(string $workspaceId, string $requestId, string $stageKey): array;

    public function exceptionReviewIsPending(string $workspaceId, string $requestId, string $stageKey): bool;
}
