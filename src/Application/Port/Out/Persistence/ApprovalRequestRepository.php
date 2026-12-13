<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

use Tetranyble\Approval\Application\Port\Out\Persistence\Records\StoredApprovalRequest;
use Tetranyble\Approval\Domain\Request\ApprovalRequestSnapshot;

interface ApprovalRequestRepository
{
    /**
     * Must execute inside an active transaction.
     * Acquires an exclusive row lock.
     */
    public function findForUpdate(
        string $workspaceId,
        string $requestId
    ): ?StoredApprovalRequest;

    /**
     * Inserts a new request.
     * Returns initial storage version: 1.
     */
    public function insert(
        ApprovalRequestSnapshot $snapshot
    ): int;

    /**
     * Atomic compare-and-swap update.
     * Throws ConcurrencyConflict if the stored
     * version differs from expectedStorageVersion.
     *
     * Returns the new storage version.
     */
    public function update(
        ApprovalRequestSnapshot $snapshot,
        int $expectedStorageVersion
    ): int;
}
