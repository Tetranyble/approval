<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use DateTimeImmutable;
use DomainException;
use Tetranyble\Approval\Application\Port\Out\Persistence\ConcurrencyConflict;
use Tetranyble\Approval\Application\Port\Out\Persistence\ManagedAssignmentRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\PublicColumns;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\Utc;

class EloquentManagedAssignmentRepository implements ManagedAssignmentRepository
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    public function current(string $workspaceId, string $workflowKey, string $stageKey): array
    {
        $query = $this->db->connection()->table('approval_managed_assignments')
            ->where('workspace_id', $workspaceId)->where('workflow_key', $workflowKey)->where('stage_key', $stageKey);
        $row = ($this->db->connection()->transactionLevel() > 0 ? $query->lockForUpdate() : $query)->first();
        if ($row === null) {
            return ['revision' => 0, 'actors' => [], 'uuid' => null];
        }
        if ($row->workspace_id !== $workspaceId || $row->workflow_key !== $workflowKey || $row->stage_key !== $stageKey) {
            throw new DomainException('Managed assignment identity mismatch');
        }
        $actors = json_decode($row->actors, true, 512, JSON_THROW_ON_ERROR);
        ksort($actors, SORT_STRING);

        return ['revision' => (int) $row->revision, 'actors' => $actors, 'uuid' => $row->uuid];
    }

    public function lockCurrentVersion(string $workspaceId, string $workflowKey, string $versionId): void
    {
        $this->db->requireTransaction();
        $db = $this->db->connection();
        $head = $db->table('approval_workflow_heads')->where('workspace_id', $workspaceId)->where('workflow_key', $workflowKey)->lockForUpdate()->first();
        if ($head === null || $head->workspace_id !== $workspaceId || $head->workflow_key !== $workflowKey || $head->active_workflow_id === null) {
            throw new DomainException('No current workflow');
        }
        $version = $db->table('approval_workflows')->where('id', $head->active_workflow_id)->lockForUpdate()->first();
        if ($version === null || $version->workspace_id !== $workspaceId || $version->workflow_key !== $workflowKey || $version->version_id !== $versionId) {
            throw new ConcurrencyConflict('Workflow is no longer current');
        }
    }

    public function replace(string $workspaceId, string $workflowKey, string $versionId, string $stageKey, array $actors, int $expectedRevision, string $actorId, DateTimeImmutable $at): array
    {
        $this->lockCurrentVersion($workspaceId, $workflowKey, $versionId);
        $before = $this->current($workspaceId, $workflowKey, $stageKey);
        if ($before['revision'] !== $expectedRevision) {
            throw new ConcurrencyConflict('Assignment revision conflict');
        }
        ksort($actors, SORT_STRING);
        if ($actors === $before['actors']) {
            return $before;
        }
        $db = $this->db->connection();
        $row = ['actors' => json_encode((object) $actors, JSON_THROW_ON_ERROR), 'revision' => $expectedRevision + 1, 'updated_at' => Utc::toDb($at)];
        if ($expectedRevision === 0) {
            $db->table('approval_managed_assignments')->insert([
                ...PublicColumns::forWorkspace($workspaceId), 'workflow_key' => $workflowKey, 'stage_key' => $stageKey, ...$row,
            ]);
        } else {
            $affected = $db->table('approval_managed_assignments')->where('workspace_id', $workspaceId)->where('workflow_key', $workflowKey)
                ->where('stage_key', $stageKey)->where('revision', $expectedRevision)->update($row);
            if ($affected !== 1) {
                throw new ConcurrencyConflict('Assignment revision conflict');
            }
        }
        $db->table('approval_workflow_admin_events')->insert([
            ...PublicColumns::forWorkspace($workspaceId), 'workflow_key' => $workflowKey, 'version_id' => $versionId,
            'operation' => 'SYNC_ASSIGNMENTS', 'actor_id' => $actorId,
            'details' => json_encode(['stage_key' => $stageKey, 'revision' => $expectedRevision + 1, 'before' => $before['actors'], 'after' => $actors], JSON_THROW_ON_ERROR),
            'occurred_at' => Utc::toDb($at),
        ]);

        return $this->current($workspaceId, $workflowKey, $stageKey);
    }

    public function history(string $workspaceId, string $workflowKey, string $stageKey, int $limit): array
    {
        return $this->db->connection()->table('approval_workflow_admin_events')->where('workspace_id', $workspaceId)
            ->where('workflow_key', $workflowKey)->where('operation', 'SYNC_ASSIGNMENTS')->where('details->stage_key', $stageKey)
            ->orderByDesc('id')->limit($limit)->get()->filter(static fn ($row): bool => $row->workspace_id === $workspaceId && $row->workflow_key === $workflowKey)
            ->map(static fn ($row): array => ['uuid' => $row->uuid, 'actor_id' => $row->actor_id, 'occurred_at' => $row->occurred_at, 'details' => json_decode($row->details, true, 512, JSON_THROW_ON_ERROR)])
            ->values()->all();
    }
}
