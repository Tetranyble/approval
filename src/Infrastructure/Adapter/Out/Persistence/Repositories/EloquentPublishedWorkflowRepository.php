<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Application\Port\Out\Persistence\PublishedWorkflowRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\PublishedWorkflowVersion;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalWorkflow;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\Utc;

class EloquentPublishedWorkflowRepository implements PublishedWorkflowRepository
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    public function findPublished(
        string $workspaceId,
        string $workflowKey,
        string $versionId
    ): ?PublishedWorkflowVersion {
        $row = $this->query()
            ->where('workspace_id', $workspaceId)
            ->where('workflow_key', $workflowKey)
            ->where('version_id', $versionId)
            ->first();

        return $row === null || $row->workspace_id !== $workspaceId || $row->workflow_key !== $workflowKey || $row->version_id !== $versionId
            ? null : $this->convert($row);
    }

    public function currentPublished(string $workspaceId, string $workflowKey): ?PublishedWorkflowVersion
    {
        // Never fall back to an older version when the latest one was retired.
        // The mutable head points to the ONLY currently available version;
        // historical versions remain accessible via findPublished() for reconstitution.
        $db = $this->db->connection();
        $activeId = $db->table('approval_workflow_heads')
            ->where('workspace_id', $workspaceId)
            ->where('workflow_key', $workflowKey)
            ->value('active_workflow_id');
        if ($activeId === null) {
            return null;
        }
        $row = $this->query()
            ->where('workspace_id', $workspaceId)
            ->where('workflow_key', $workflowKey)
            ->where('id', $activeId)
            ->first();
        if ($row === null || $row->workspace_id !== $workspaceId || $row->workflow_key !== $workflowKey) {
            throw new DomainException('Active workflow publication pointer is inconsistent');
        }

        return $this->convert($row);
    }

    private function query(): Builder
    {
        $model = new ApprovalWorkflow;
        $model->setConnection($this->db->connectionName());

        return $model->newQuery();
    }

    private function convert(ApprovalWorkflow $row): PublishedWorkflowVersion
    {
        $definition = WorkflowDefinition::fromArray($row->definition);
        if (
            $definition->workspaceId !== (string) $row->workspace_id ||
            $definition->workflowKey !== (string) $row->workflow_key ||
            $definition->versionId !== (string) $row->version_id ||
            ! hash_equals((string) $row->content_hash, $definition->contentHash)
        ) {
            throw new DomainException('Published workflow identity or hash mismatch');
        }

        return new PublishedWorkflowVersion(
            $definition,
            Utc::fromDb($row->getRawOriginal('published_at'))
        );
    }
}
