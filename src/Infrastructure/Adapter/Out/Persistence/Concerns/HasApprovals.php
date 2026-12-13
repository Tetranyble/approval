<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns;

use LogicException;
use Tetranyble\Approval\Application\Port\In\ApprovalSubjectQueries;

/**
 * Host Eloquent-model convenience API. The host model MUST implement
 * ApprovalSubject and MUST provide approvalWorkflowKey().
 *
 * These methods call guarded application queries, not raw Eloquent relations.
 */
trait HasApprovals
{
    abstract public function approvalWorkflowKey(): string;

    public function approvalWorkspaceId(): string
    {
        $id = $this->getAttribute('workspace_id');
        if (! is_string($id) || trim($id) === '') {
            throw new LogicException('Persisted approval subject requires workspace_id');
        }

        return $id;
    }

    public function approvalSubjectType(): string
    {
        return $this->getMorphClass();
    }

    public function approvalSubjectId(): string
    {
        if (! $this->exists || $this->getKey() === null) {
            throw new LogicException('Approval subject must be persisted before approval');
        }

        return (string) $this->getKey();
    }

    /** @return list<array<string, string|null>> */
    public function approvals(string $actorId, int $limit = 20): array
    {
        return app(ApprovalSubjectQueries::class)->history($this, $actorId, $limit);
    }

    public function latestApproval(string $actorId): ?array
    {
        return app(ApprovalSubjectQueries::class)->latest($this, $actorId);
    }

    public function hasPendingApproval(string $actorId): bool
    {
        return app(ApprovalSubjectQueries::class)->hasPending($this, $actorId);
    }

    public function isApprovalAuthorized(string $actorId): bool
    {
        return app(ApprovalSubjectQueries::class)->isAuthorized($this, $actorId);
    }
}
