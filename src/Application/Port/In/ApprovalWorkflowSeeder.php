<?php

namespace Tetranyble\Approval\Application\Port\In;

interface ApprovalWorkflowSeeder
{
    /**
     * @param  array<int|string, mixed>  $workspaces  Workspace ID => list of workflow definitions (without workspace_id).
     * @return array{published: int, activated: int, unchanged: int, retained: int, detached: int}
     */
    public function seed(array $workspaces, string $actorId, bool $sync = false): array;
}
