<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

use Tetranyble\Approval\Application\Port\Out\Persistence\Records\ApprovalAssignmentSnapshot;

interface ApprovalAssignmentRepository
{
    public function findForStage(
        string $workspaceId,
        string $requestId,
        string $stageKey
    ): ?ApprovalAssignmentSnapshot;

    /**
     * Insert immutable frozen assignments.
     *
     * Identical data: idempotent no-op.
     * Conflicting data: raise an error.
     */
    public function insertIfAbsent(
        ApprovalAssignmentSnapshot $snapshot
    ): void;
}
