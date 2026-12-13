<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

use DateTimeImmutable;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\DueTimeoutAction;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\TimeoutActionRecord;

/** All mutation methods require an active transaction and the parent approval row lock. */
interface ApprovalTimeoutActionRepository
{
    public function ensureScheduled(TimeoutActionRecord $record): void;

    /** @return list<DueTimeoutAction> Nonlocking, potentially stale scan; processor revalidates under parent lock. */
    public function findDue(DateTimeImmutable $asOf, int $limit): array;

    /** @return array{record: TimeoutActionRecord, status: string}|null */
    public function findForUpdate(DueTimeoutAction $due): ?array;

    /** @return list<string> */
    public function recordedActionIds(string $workspaceId, string $requestId, string $stageKey): array;

    public function finish(DueTimeoutAction $due, string $status, DateTimeImmutable $at): void;

    /** Caller holds the parent approval lock. */
    public function finishByKey(
        string $workspaceId, string $requestId, string $stageKey, string $actionId,
        string $status, DateTimeImmutable $at
    ): void;

    /** Mark a deadline enforced by another command, e.g. a late vote attempt. */
    public function markExpiredStage(string $workspaceId, string $requestId, string $stageKey, DateTimeImmutable $at): void;

    /** Cancel only pending actions on non-active stages. */
    public function cancelInactive(string $workspaceId, string $requestId, array $activeStages, DateTimeImmutable $at): void;
}
