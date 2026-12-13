<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalPublicIdRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;

class EloquentApprovalPublicIdRepository implements ApprovalPublicIdRepository
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    public function internalRequestId(string $workspaceId, string $uuid): ?string
    {
        $row = $this->db->connection()->table('approvals')
            ->where('workspace_id', $workspaceId)->where('uuid', $uuid)->first(['workspace_id', 'uuid', 'request_id']);

        return $row === null || $row->workspace_id !== $workspaceId || $row->uuid !== $uuid
            ? null : $row->request_id;
    }

    public function publicRequestUuid(string $workspaceId, string $requestId): ?string
    {
        $row = $this->db->connection()->table('approvals')
            ->where('workspace_id', $workspaceId)->where('request_id', $requestId)->first(['workspace_id', 'request_id', 'uuid']);

        return $row === null || $row->workspace_id !== $workspaceId || $row->request_id !== $requestId
            ? null : $row->uuid;
    }
}
