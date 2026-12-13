<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Authorization;

use Illuminate\Auth\Access\AuthorizationException;
use Tetranyble\Approval\Application\Port\Out\ApprovalPermissionAuthorizer;

/** Fail-closed shared permission mechanics; no implicit grants or role assumptions. */
abstract class AbstractPermissionApprovalGuard
{
    public function __construct(protected ApprovalPermissionAuthorizer $permissions) {}

    /** @param array<string, scalar|null> $context */
    protected function assertAllowed(
        string $actorId,
        string $workspaceId,
        string $ability,
        array $context = [],
    ): void {
        if (! $this->isAllowed($actorId, $workspaceId, $ability, $context)) {
            throw new AuthorizationException('Approval permission denied');
        }
    }

    /** @param array<string, scalar|null> $context */
    protected function isAllowed(
        string $actorId,
        string $workspaceId,
        string $ability,
        array $context = [],
    ): bool {
        return trim($actorId) !== ''
            && trim($workspaceId) !== ''
            && $this->permissions->allows($actorId, $workspaceId, $ability, $context);
    }
}
