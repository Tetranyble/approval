<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use DateTimeImmutable;
use DomainException;
use Illuminate\Database\QueryException;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Application\DTO\WorkflowDraftRecord;
use Tetranyble\Approval\Application\DTO\WorkflowVersionRecord;
use Tetranyble\Approval\Application\Port\Out\Persistence\ConcurrencyConflict;
use Tetranyble\Approval\Application\Port\Out\Persistence\WorkflowAdministrationRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\PublicColumns;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\Utc;

class EloquentWorkflowAdministrationRepository implements WorkflowAdministrationRepository
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    public function createDraft(WorkflowDefinition $definition, string $actorId, DateTimeImmutable $at): WorkflowDraftRecord
    {
        $this->db->requireTransaction();
        $workspace = $definition->workspaceId;
        $key = $definition->workflowKey;
        $version = $definition->versionId;
        if ($this->db->connection()->table('approval_workflows')
            ->where('workspace_id', $workspace)->where('workflow_key', $key)
            ->where('version_id', $version)->exists()) {
            throw new DomainException('Workflow version was already published');
        }
        $definitionJson = $this->canonicalJson($definition);
        try {
            $this->db->connection()->table('approval_workflow_drafts')->insert([
                ...PublicColumns::forWorkspace($workspace),
                'workflow_key' => $key, 'version_id' => $version,
                'definition' => $definitionJson, 'content_hash' => $definition->contentHash,
                'draft_revision' => 1, 'status' => 'DRAFT',
                'created_by' => $actorId, 'updated_by' => $actorId,
                'created_at' => Utc::toDb($at), 'updated_at' => Utc::toDb($at),
            ]);
        } catch (QueryException $e) {
            throw new ConcurrencyConflict('Workflow draft version already exists', previous: $e);
        }
        $row = $this->db->connection()->table('approval_workflow_drafts')
            ->where('workspace_id', $workspace)->where('workflow_key', $key)
            ->where('version_id', $version)->first();
        $this->event($workspace, $key, $version, 'DRAFT_CREATED', $actorId, ['revision' => 1], $at);

        return $this->mapDraft($row);
    }

    public function findDraft(string $workspaceId, string $uuid): ?WorkflowDraftRecord
    {
        $row = $this->db->connection()->table('approval_workflow_drafts')
            ->where('workspace_id', $workspaceId)->where('uuid', $uuid)->first();

        return $row === null ? null : $this->mapDraft($row);
    }

    public function replaceDraft(
        WorkflowDefinition $definition, string $uuid, int $expectedRevision,
        string $actorId, DateTimeImmutable $at
    ): WorkflowDraftRecord {
        $this->db->requireTransaction();
        $row = $this->db->connection()->table('approval_workflow_drafts')
            ->where('workspace_id', $definition->workspaceId)->where('uuid', $uuid)
            ->lockForUpdate()->first();
        if ($row === null) {
            throw new DomainException('Workflow draft not found');
        }
        if ($row->status !== 'DRAFT' || (int) $row->draft_revision !== $expectedRevision) {
            throw new ConcurrencyConflict('Workflow draft changed or already published');
        }
        if ($row->workflow_key !== $definition->workflowKey || $row->version_id !== $definition->versionId) {
            throw new DomainException('Workflow version identity cannot change');
        }
        $changed = $this->db->connection()->table('approval_workflow_drafts')
            ->where('id', $row->id)->where('draft_revision', $expectedRevision)
            ->where('status', 'DRAFT')->update([
                'definition' => $this->canonicalJson($definition),
                'content_hash' => $definition->contentHash,
                'draft_revision' => $expectedRevision + 1,
                'updated_by' => $actorId, 'updated_at' => Utc::toDb($at),
            ]);
        if ($changed !== 1) {
            throw new ConcurrencyConflict('Draft compare-and-swap failed');
        }
        $this->event($definition->workspaceId, $definition->workflowKey, $definition->versionId,
            'DRAFT_UPDATED', $actorId, ['revision' => $expectedRevision + 1], $at);

        return $this->findDraft($definition->workspaceId, $uuid);
    }

    public function publishDraft(
        string $workspaceId, string $draftUuid, int $expectedRevision,
        string $actorId, DateTimeImmutable $at
    ): WorkflowVersionRecord {
        $this->db->requireTransaction();
        $draft = $this->db->connection()->table('approval_workflow_drafts')
            ->where('workspace_id', $workspaceId)->where('uuid', $draftUuid)->first();
        if ($draft === null) {
            throw new DomainException('Workflow draft not found');
        }
        // Serialize all competing publishers for one workspace/workflow before locking the draft.
        $head = $this->lockHead($workspaceId, (string) $draft->workflow_key, $at);
        $draft = $this->db->connection()->table('approval_workflow_drafts')
            ->where('id', $draft->id)->lockForUpdate()->first();
        if ($draft->status !== 'DRAFT' || (int) $draft->draft_revision !== $expectedRevision) {
            throw new ConcurrencyConflict('Workflow draft revision changed or already published');
        }
        $definition = $this->definitionFromRow($draft);
        if ($this->db->connection()->table('approval_workflows')
            ->where('workspace_id', $workspaceId)->where('workflow_key', $draft->workflow_key)
            ->where('version_id', $draft->version_id)->exists()) {
            throw new DomainException('Published workflow version is immutable and cannot be replaced');
        }
        $id = (int) $this->db->connection()->table('approval_workflows')->insertGetId([
            ...PublicColumns::forWorkspace($workspaceId),
            'workflow_key' => $draft->workflow_key, 'version_id' => $draft->version_id,
            'definition' => $draft->definition, 'content_hash' => $definition->contentHash,
            'published_at' => Utc::toDb($at),
        ]);
        $changed = $this->db->connection()->table('approval_workflow_drafts')
            ->where('id', $draft->id)->where('draft_revision', $expectedRevision)
            ->where('status', 'DRAFT')->update([
                'status' => 'PUBLISHED', 'published_workflow_id' => $id,
                'updated_by' => $actorId, 'updated_at' => Utc::toDb($at),
            ]);
        if ($changed !== 1) {
            throw new ConcurrencyConflict('Draft publication race detected');
        }
        $this->db->connection()->table('approval_workflow_heads')->where('id', $head->id)
            ->update(['active_workflow_id' => $id, 'updated_at' => Utc::toDb($at)]);
        $this->event($workspaceId, $draft->workflow_key, $draft->version_id, 'VERSION_PUBLISHED',
            $actorId, ['content_hash' => $definition->contentHash], $at);
        $version = $this->db->connection()->table('approval_workflows')->where('id', $id)->first();

        return $this->mapVersion($version, true);
    }

    public function retireCurrent(
        string $workspaceId, string $publishedUuid, string $actorId,
        string $reasonCode, DateTimeImmutable $at
    ): WorkflowVersionRecord {
        $this->db->requireTransaction();
        $row = $this->db->connection()->table('approval_workflows')
            ->where('workspace_id', $workspaceId)->where('uuid', $publishedUuid)->first();
        if ($row === null) {
            throw new DomainException('Published workflow version not found');
        }
        $head = $this->lockHead($workspaceId, (string) $row->workflow_key, $at);
        if ((int) ($head->active_workflow_id ?? 0) !== (int) $row->id) {
            throw new DomainException('Only the currently active published version can be retired');
        }
        $this->db->connection()->table('approval_workflow_heads')->where('id', $head->id)
            ->update(['active_workflow_id' => null, 'updated_at' => Utc::toDb($at)]);
        $this->event($workspaceId, $row->workflow_key, $row->version_id, 'VERSION_RETIRED',
            $actorId, ['reason_code' => $reasonCode], $at);

        // The published row is intentionally unchanged: existing approvals must restore it.
        return $this->mapVersion($row, false);
    }

    public function findVersion(string $workspaceId, string $uuid): ?WorkflowVersionRecord
    {
        $row = $this->db->connection()->table('approval_workflows')
            ->where('workspace_id', $workspaceId)->where('uuid', $uuid)->first();

        return $row === null ? null : $this->mapVersion($row, $this->isCurrent($row));
    }

    public function drafts(string $workspaceId, ?string $workflowKey, int $limit = 50): array
    {
        $query = $this->db->connection()->table('approval_workflow_drafts')
            ->where('workspace_id', $workspaceId);
        if ($workflowKey !== null) {
            $query->where('workflow_key', $workflowKey);
        }

        return $query->orderByDesc('id')->limit($limit)->get()
            ->map(fn (object $row): WorkflowDraftRecord => $this->mapDraft($row))->all();
    }

    public function versions(string $workspaceId, ?string $workflowKey, int $limit = 50): array
    {
        $query = $this->db->connection()->table('approval_workflows')
            ->where('workspace_id', $workspaceId);
        if ($workflowKey !== null) {
            $query->where('workflow_key', $workflowKey);
        }

        return $query->orderByDesc('published_at')->orderByDesc('id')->limit($limit)->get()
            ->map(fn (object $row): WorkflowVersionRecord => $this->mapVersion($row, $this->isCurrent($row)))->all();
    }

    private function lockHead(string $workspaceId, string $workflowKey, DateTimeImmutable $at): object
    {
        $db = $this->db->connection();
        $db->table('approval_workflow_heads')->insertOrIgnore([
            ...PublicColumns::forWorkspace($workspaceId),
            'workflow_key' => $workflowKey,
            'active_workflow_id' => null,
            'updated_at' => Utc::toDb($at),
        ]);

        return $db->table('approval_workflow_heads')
            ->where('workspace_id', $workspaceId)->where('workflow_key', $workflowKey)
            ->lockForUpdate()->first()
            ?? throw new DomainException('Unable to lock workflow publication pointer');
    }

    private function isCurrent(object $row): bool
    {
        return (int) ($this->db->connection()->table('approval_workflow_heads')
            ->where('workspace_id', $row->workspace_id)
            ->where('workflow_key', $row->workflow_key)->value('active_workflow_id') ?? 0) === (int) $row->id;
    }

    private function mapVersion(object $row, bool $current): WorkflowVersionRecord
    {
        $definition = $this->definitionFromRow($row);

        return new WorkflowVersionRecord(
            (string) $row->uuid, (string) $row->workspace_id,
            (string) $row->workflow_key, (string) $row->version_id,
            $this->decode($row->definition), $definition->contentHash,
            Utc::fromDb($row->published_at), $current,
        );
    }

    private function mapDraft(object $row): WorkflowDraftRecord
    {
        $definition = $this->definitionFromRow($row);

        return new WorkflowDraftRecord(
            (string) $row->uuid, (string) $row->workspace_id,
            (string) $row->workflow_key, (string) $row->version_id,
            $this->decode($row->definition), $definition->contentHash,
            (int) $row->draft_revision, (string) $row->status,
            Utc::fromDb($row->created_at), Utc::fromDb($row->updated_at),
        );
    }

    private function definitionFromRow(object $row): WorkflowDefinition
    {
        $definition = WorkflowDefinition::fromArray($this->decode($row->definition));
        if ($definition->workspaceId !== $row->workspace_id ||
            $definition->workflowKey !== $row->workflow_key ||
            $definition->versionId !== $row->version_id ||
            ! hash_equals((string) $row->content_hash, $definition->contentHash)) {
            throw new DomainException('Stored workflow identity or content hash mismatch');
        }

        return $definition;
    }

    private function decode(mixed $json): array
    {
        if (is_array($json)) {
            return $json;
        }
        $value = json_decode((string) $json, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($value)) {
            throw new DomainException('Workflow definition must be a JSON object');
        }

        return $value;
    }

    private function canonicalJson(WorkflowDefinition $definition): string
    {
        // Must match WorkflowDefinition::fromArray hash canonicalization.
        $data = [
            'workspace_id' => $definition->workspaceId,
            'workflow_key' => $definition->workflowKey,
            'version_id' => $definition->versionId,
            'stages' => $definition->stages,
        ];
        $canonicalize = function (array $values) use (&$canonicalize): array {
            foreach ($values as $key => $value) {
                if (is_array($value)) {
                    $values[$key] = $canonicalize($value);
                }
            }
            if (! array_is_list($values)) {
                ksort($values, SORT_STRING);
            }

            return $values;
        };

        return json_encode($canonicalize($data), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    private function event(
        string $workspaceId, string $workflowKey, string $versionId, string $operation,
        string $actorId, array $details, DateTimeImmutable $at
    ): void {
        $this->db->connection()->table('approval_workflow_admin_events')->insert([
            ...PublicColumns::forWorkspace($workspaceId),
            'workflow_key' => $workflowKey,
            'version_id' => $versionId,
            'operation' => $operation,
            'actor_id' => $actorId,
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'occurred_at' => Utc::toDb($at),
        ]);
    }
}
