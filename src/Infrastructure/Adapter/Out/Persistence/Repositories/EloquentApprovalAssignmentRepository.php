<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use DomainException;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalAssignmentRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\ApprovalAssignmentSnapshot;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\ApprovalSlot;
use Tetranyble\Approval\Domain\Assignment\AssignmentStrategy;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\PublicColumns;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\Utc;

class EloquentApprovalAssignmentRepository implements ApprovalAssignmentRepository
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    public function findForStage(
        string $workspaceId,
        string $requestId,
        string $stageKey
    ): ?ApprovalAssignmentSnapshot {
        $root = $this->root($workspaceId, $requestId, false);
        if ($root === null) {
            return null;
        }

        $query = $this->db->connection()->table('approval_assignments')
            ->where('approval_id', $root->id)
            ->where('stage_key', $stageKey);
        $row = ($this->db->connection()->transactionLevel() > 0 ? $query->lockForUpdate() : $query)->first();

        return $row === null ? null : $this->fromRow($root, $row);
    }

    public function insertIfAbsent(ApprovalAssignmentSnapshot $snapshot): void
    {
        $this->db->requireTransaction();
        $root = $this->root($snapshot->workspaceId, $snapshot->requestId, true);
        if ($root === null) {
            throw new DomainException('Assignment request does not exist');
        }
        if ((string) $root->workflow_version_id !== $snapshot->workflowVersionId) {
            throw new DomainException('Assignment workflow version mismatch');
        }

        $stage = $this->db->connection()->table('approval_stages')
            ->where('approval_id', $root->id)
            ->where('stage_key', $snapshot->stageKey)
            ->lockForUpdate()->first();
        if (
            $stage === null ||
            $stage->activated_at === null ||
            Utc::toDb($snapshot->resolvedAt) < $stage->activated_at
        ) {
            throw new DomainException('Assignments require an activated stage');
        }

        $existing = $this->db->connection()->table('approval_assignments')
            ->where('approval_id', $root->id)
            ->where('stage_key', $snapshot->stageKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if ($this->sameSnapshot($snapshot, $this->fromRow($root, $existing))) {
                $indexed = $this->db->connection()->table('approval_assignment_slots')
                    ->where('approval_id', $root->id)
                    ->where('stage_key', $snapshot->stageKey)
                    ->orderBy('ordinal')->lockForUpdate()->get(['principal_id', 'weight', 'ordinal']);
                if ($indexed->count() !== count($snapshot->slots)) {
                    throw new DomainException('Frozen assignment index is incomplete');
                }
                foreach ($indexed as $i => $row) {
                    $slot = $snapshot->slots[$i];
                    if ($row->principal_id !== $slot->principalId ||
                        (int) $row->weight !== $slot->weight ||
                        (int) $row->ordinal !== $slot->ordinal) {
                        throw new DomainException('Frozen assignment index differs from stored snapshot');
                    }
                }

                return;
            }
            throw new DomainException('Conflicting frozen assignment snapshot');
        }
        if ($stage->status !== 'ACTIVE') {
            throw new DomainException('Cannot create assignment after stage closure');
        }

        $slots = array_map(
            static fn (ApprovalSlot $slot): array => [
                'principal_id' => $slot->principalId,
                'weight' => $slot->weight,
                'ordinal' => $slot->ordinal,
            ],
            $snapshot->slots
        );

        $this->db->connection()->table('approval_assignments')->insert([
            'approval_id' => $root->id,
            ...PublicColumns::forWorkspace($snapshot->workspaceId),
            'stage_key' => $snapshot->stageKey,
            'workflow_version_id' => $snapshot->workflowVersionId,
            'scope_key' => $snapshot->scopeKey,
            'strategy' => $snapshot->strategy->value,
            'resolved_at' => Utc::toDb($snapshot->resolvedAt),
            'business_ordered' => $snapshot->businessOrdered,
            'provenance_hash' => $snapshot->provenanceHash,
            'slots' => json_encode($slots, JSON_THROW_ON_ERROR),
            'position_actors' => $snapshot->positionActors === [] ? null : json_encode($snapshot->positionActors, JSON_THROW_ON_ERROR),
        ]);

        // Indexed projection of immutable frozen slots, in the SAME transaction.
        $this->db->connection()->table('approval_assignment_slots')->insert(
            array_map(static fn (array $slot): array => [
                'approval_id' => $root->id,
                ...PublicColumns::forWorkspace($snapshot->workspaceId),
                'stage_key' => $snapshot->stageKey,
                'principal_id' => $slot['principal_id'],
                'weight' => $slot['weight'],
                'ordinal' => $slot['ordinal'],
            ], $slots)
        );
    }

    private function root(string $workspaceId, string $requestId, bool $lock): ?Approval
    {
        $model = new Approval;
        $model->setConnection($this->db->connectionName());
        $query = $model->newQuery()
            ->where('workspace_id', $workspaceId)
            ->where('request_id', $requestId);

        $row = ($lock || $this->db->connection()->transactionLevel() > 0 ? $query->lockForUpdate() : $query)->first();

        return $row === null || $row->workspace_id !== $workspaceId || $row->request_id !== $requestId ? null : $row;
    }

    private function fromRow(Approval $root, object $row): ApprovalAssignmentSnapshot
    {
        if ($row->workspace_id !== $root->workspace_id) {
            throw new DomainException('Frozen assignment workspace mismatch');
        }
        $raw = json_decode($row->slots, true, 512, JSON_THROW_ON_ERROR);
        $slots = array_map(
            static fn (array $slot): ApprovalSlot => new ApprovalSlot(
                $slot['principal_id'],
                (int) $slot['weight'],
                (int) $slot['ordinal'],
            ),
            $raw
        );

        return new ApprovalAssignmentSnapshot(
            requestId: (string) $root->request_id,
            stageKey: (string) $row->stage_key,
            workspaceId: (string) $root->workspace_id,
            workflowVersionId: (string) $row->workflow_version_id,
            scopeKey: (string) $row->scope_key,
            strategy: AssignmentStrategy::from((string) $row->strategy),
            resolvedAt: Utc::fromDb($row->resolved_at),
            businessOrdered: (bool) $row->business_ordered,
            provenanceHash: (string) $row->provenance_hash,
            slots: $slots,
            positionActors: $row->position_actors === null ? [] : json_decode($row->position_actors, true, 512, JSON_THROW_ON_ERROR),
        );
    }

    private static function canonicalPositions(array $positions): array
    {
        ksort($positions, SORT_STRING);

        return $positions;
    }

    private function sameSnapshot(ApprovalAssignmentSnapshot $one, ApprovalAssignmentSnapshot $two): bool
    {
        if (
            $one->requestId !== $two->requestId ||
            $one->stageKey !== $two->stageKey ||
            $one->workspaceId !== $two->workspaceId ||
            $one->workflowVersionId !== $two->workflowVersionId ||
            $one->scopeKey !== $two->scopeKey ||
            $one->strategy !== $two->strategy ||
            $one->businessOrdered !== $two->businessOrdered ||
            $one->provenanceHash !== $two->provenanceHash ||
            self::canonicalPositions($one->positionActors) !== self::canonicalPositions($two->positionActors) ||
            Utc::toDb($one->resolvedAt) !== Utc::toDb($two->resolvedAt) ||
            count($one->slots) !== count($two->slots)
        ) {
            return false;
        }

        foreach ($one->slots as $i => $slot) {
            $other = $two->slots[$i];
            if (
                $slot->principalId !== $other->principalId ||
                $slot->weight !== $other->weight ||
                $slot->ordinal !== $other->ordinal
            ) {
                return false;
            }
        }

        return true;
    }
}
