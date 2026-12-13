<?php

namespace Tetranyble\Approval\Application\Port\In;

interface ApprovalQueries
{
    /** @return array<string,mixed>|null */
    public function find(string $workspaceId, string $requestId, string $actorId): ?array;

    /** @return array{items:list<array<string,mixed>>,next_cursor:?string} */
    public function search(string $workspaceId, string $actorId, ?string $status, ?string $before, int $limit): array;

    /** @return array{items:list<array<string,mixed>>,next_cursor:?string} */
    public function inbox(string $workspaceId, string $actorId, ?string $before, int $limit): array;

    /** @return array{items:list<array<string,mixed>>,next_cursor:?string} */
    public function exceptionInbox(string $workspaceId, string $actorId, ?string $before, int $limit): array;

    /** @return array{items:list<array<string,mixed>>,next_cursor:?string}|null */
    public function history(string $workspaceId, string $requestId, string $actorId, ?string $before, int $limit): ?array;
}
