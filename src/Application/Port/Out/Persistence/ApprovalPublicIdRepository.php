<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

/** Only HTTP adapters translate public ULIDs; domain identifiers remain private. */
interface ApprovalPublicIdRepository
{
    public function internalRequestId(string $workspaceId, string $uuid): ?string;

    public function publicRequestUuid(string $workspaceId, string $requestId): ?string;
}
