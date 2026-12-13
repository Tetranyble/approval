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
        $value = $this->db->connection()->table('approvals')
            ->where('workspace_id', $workspaceId)->where('uuid', $uuid)->value('request_id');

        return $value === null ? null : (string) $value;
    }

    public function publicRequestUuid(string $workspaceId, string $requestId): ?string
    {
        $value = $this->db->connection()->table('approvals')
            ->where('workspace_id', $workspaceId)->where('request_id', $requestId)->value('uuid');

        return $value === null ? null : (string) $value;
    }
}
