<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Authorization;

use Tetranyble\Approval\Application\Port\Out\ApprovalPermissionAuthorizer;

class PermissionBasedApprovalAccessGuard extends AbstractApprovalAccessGuard
{
    public function __construct(private ApprovalPermissionAuthorizer $permissions) {}

    protected function allows(string $actorId, string $workspaceId, string $ability, array $context): bool
    {
        return $this->permissions->allows($actorId, $workspaceId, $ability, $context);
    }
}
