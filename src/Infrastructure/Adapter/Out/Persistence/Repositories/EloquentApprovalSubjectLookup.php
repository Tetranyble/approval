<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use InvalidArgumentException;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalSubjectLookup;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;

class EloquentApprovalSubjectLookup implements ApprovalSubjectLookup
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    public function requestIds(
        string $workspaceId,
        string $subjectType,
        string $subjectId,
        ?string $workflowKey,
        int $limit,
    ): array {
        if ($limit < 1 || $limit > 100) {
            throw new InvalidArgumentException('Subject request limit must be 1..100');
        }

        return $this->db->connection()->table('approvals')
            ->where('workspace_id', $workspaceId)
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->when($workflowKey !== null, static fn ($query) => $query->where('workflow_key', $workflowKey))
            ->orderByDesc('id')
            ->limit($limit)
            ->pluck('request_id')
            ->map(static fn ($id): string => (string) $id)
            ->all();
    }
}
