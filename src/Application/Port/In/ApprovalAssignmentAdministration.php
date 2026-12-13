<?php

namespace Tetranyble\Approval\Application\Port\In;

interface ApprovalAssignmentAdministration
{
    public function positions(string $workspaceId, string $actorId, string $workflowReference, string $stageKey): array;

    /** @param list<array{position_key:string,actor_id:string|int}> $assignments */
    public function sync(string $workspaceId, string $actorId, string $workflowReference, string $stageKey, array $assignments, int $expectedRevision): array;

    public function history(string $workspaceId, string $actorId, string $workflowReference, string $stageKey, int $limit = 50): array;
}
