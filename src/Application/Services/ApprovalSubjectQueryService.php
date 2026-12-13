<?php

namespace Tetranyble\Approval\Application\Services;

use InvalidArgumentException;
use Tetranyble\Approval\Application\Port\In\ApprovalQueries;
use Tetranyble\Approval\Application\Port\In\ApprovalSubject;
use Tetranyble\Approval\Application\Port\In\ApprovalSubjectQueries;
use Tetranyble\Approval\Application\Port\Out\ApprovalReadAccessGuard;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalSubjectLookup;

/** Query-only facade for host business entities; never exposes underlying Eloquent models. */
readonly class ApprovalSubjectQueryService implements ApprovalSubjectQueries
{
    public function __construct(
        private ApprovalSubjectLookup $lookup,
        private ApprovalQueries $queries,
        private ApprovalReadAccessGuard $access,
    ) {}

    public function latest(ApprovalSubject $subject, string $actorId): ?array
    {
        return $this->history($subject, $actorId, 1)[0] ?? null;
    }

    public function history(ApprovalSubject $subject, string $actorId, int $limit = 20): array
    {
        if ($limit < 1 || $limit > 100 || trim($actorId) === '') {
            throw new InvalidArgumentException('Actor and limit must be valid');
        }

        foreach ([
            $subject->approvalWorkspaceId(),
            $subject->approvalSubjectType(),
            $subject->approvalSubjectId(),
            $subject->approvalWorkflowKey(),
        ] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Approval subject identity is incomplete');
            }
        }

        // Authorization precedes lookup to avoid side-channel existence disclosure.
        $this->access->assertCanList($subject->approvalWorkspaceId(), $actorId);

        $ids = $this->lookup->requestIds(
            $subject->approvalWorkspaceId(),
            $subject->approvalSubjectType(),
            $subject->approvalSubjectId(),
            $subject->approvalWorkflowKey(),
            $limit,
        );

        $items = [];
        foreach ($ids as $id) {
            // find() independently enforces per-request view authorization.
            $view = $this->queries->find($subject->approvalWorkspaceId(), $id, $actorId);
            if ($view === null) {
                continue;
            }

            if (
                $view['workspace_id'] !== $subject->approvalWorkspaceId() ||
                $view['subject_type'] !== $subject->approvalSubjectType() ||
                (string) $view['subject_id'] !== $subject->approvalSubjectId() ||
                $view['workflow_key'] !== $subject->approvalWorkflowKey()
            ) {
                throw new \LogicException('Subject lookup returned a foreign request');
            }

            $items[] = [
                'uuid' => (string) $view['uuid'],
                'status' => (string) $view['status'],
                'workflow_key' => (string) $view['workflow_key'],
                'workflow_version_id' => (string) $view['workflow_version_id'],
                'last_changed_at' => $view['last_changed_at'] ?? null,
            ];
        }

        return $items;
    }

    public function hasPending(ApprovalSubject $subject, string $actorId): bool
    {
        return ($this->latest($subject, $actorId)['status'] ?? null) === 'IN_PROGRESS';
    }

    public function isAuthorized(ApprovalSubject $subject, string $actorId): bool
    {
        return ($this->latest($subject, $actorId)['status'] ?? null) === 'AUTHORIZED';
    }
}
