<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

use DateTimeImmutable;

interface ManagedAssignmentRepository
{
    /** @return array{revision:int, actors:array<string,string>, uuid:?string} */
    public function current(string $workspaceId, string $workflowKey, string $stageKey): array;

    /** Locks the workflow head in the current transaction and checks the version is current. */
    public function lockCurrentVersion(string $workspaceId, string $workflowKey, string $versionId): void;

    /** @param array<string,string> $actors */
    public function replace(string $workspaceId, string $workflowKey, string $versionId, string $stageKey, array $actors, int $expectedRevision, string $actorId, DateTimeImmutable $at): array;

    /** @return list<array<string,mixed>> */
    public function history(string $workspaceId, string $workflowKey, string $stageKey, int $limit): array;
}
