<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

/** Read-only, workspace-scoped projection port. Never mutates approval domain state. */
interface ApprovalQueryRepository
{
    /** @return array<string,mixed>|null */
    public function find(string $workspaceId, string $requestId): ?array;

    /** @return array{items:list<array<string,mixed>>,next_cursor:?string} */
    public function search(string $workspaceId, ?string $status, ?string $before, int $limit): array;

    /** Pending direct-principal slots only; delegated work is resolved by the command service. */
    /** @return array{items:list<array<string,mixed>>,next_cursor:?string} */
    public function inbox(string $workspaceId, string $actorId, ?string $before, int $limit): array;

    /** Unfiltered review candidates; the application filters using its host access guard. */
    /** @return array{items:list<array<string,mixed>>,next_cursor:?string} */
    public function exceptionCandidates(string $workspaceId, ?string $before, int $limit): array;

    /** @return array{items:list<array<string,mixed>>,next_cursor:?string} */
    public function history(string $workspaceId, string $requestId, ?string $before, int $limit): array;
}
