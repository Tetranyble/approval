<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence;

use Tetranyble\Approval\Application\Port\Out\Persistence\Records\PublishedWorkflowVersion;

interface PublishedWorkflowRepository
{
    public function findPublished(
        string $workspaceId,
        string $workflowKey,
        string $versionId
    ): ?PublishedWorkflowVersion;

    public function currentPublished(
        string $workspaceId,
        string $workflowKey
    ): ?PublishedWorkflowVersion;
}
