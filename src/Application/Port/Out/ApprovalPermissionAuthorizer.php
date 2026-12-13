<?php

namespace Tetranyble\Approval\Application\Port\Out;

/**
 * Host permission source. Never trust request payloads for actor or workspace.
 *
 * An unrecognized ability MUST return false. Context may contain private IDs.
 */
interface ApprovalPermissionAuthorizer
{
    /** @param array<string, scalar|null> $context */
    public function allows(
        string $actorId,
        string $workspaceId,
        string $ability,
        array $context = [],
    ): bool;
}
