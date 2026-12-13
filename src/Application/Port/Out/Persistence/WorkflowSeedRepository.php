<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

use DateTimeImmutable;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;

interface WorkflowSeedRepository
{
    /** @return list<string> */
    public function activeKeys(string $workspaceId): array;

    /**
     * Publish missing versions; sync may activate an existing matching version.
     *
     * @return 'published'|'activated'|'unchanged'|'retained'
     */
    public function seedVersion(WorkflowDefinition $definition, bool $sync, string $actorId, DateTimeImmutable $at): string;

    /** Retire only active versions previously activated by the catalog. */
    public function detachSeeded(string $workspaceId, string $workflowKey, string $actorId, DateTimeImmutable $at): bool;
}
