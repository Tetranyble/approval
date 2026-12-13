<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use DateTimeImmutable;
use DomainException;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalTimeoutActionRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\DueTimeoutAction;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\TimeoutActionRecord;
use Tetranyble\Approval\Domain\Timeout\TimeoutActionType;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\PublicColumns;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\Utc;

class EloquentApprovalTimeoutActionRepository implements ApprovalTimeoutActionRepository
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    public function ensureScheduled(TimeoutActionRecord $record): void
    {
        $this->db->requireTransaction();
        $db = $this->db->connection();
        $approval = $db->table('approvals')->where('workspace_id', $record->workspaceId)
            ->where('request_id', $record->requestId)->first(['id']);
        if ($approval === null) {
            throw new DomainException('Timeout action parent not found');
        }
        $existing = $db->table('approval_timeout_actions')
            ->where('approval_id', $approval->id)->where('stage_key', $record->stageKey)
            ->where('action_id', $record->actionId)->first();
        if ($existing !== null) {
            $storedDueAt = Utc::fromDb((string) $existing->due_at);
            if ($existing->action_type !== $record->type->value ||
                $existing->handler_key !== $record->handlerKey ||
                $storedDueAt === null || Utc::toDb($record->dueAt) !== Utc::toDb($storedDueAt)) {
                throw new DomainException('Frozen timeout action was modified');
            }

            return;
        }
        $db->table('approval_timeout_actions')->insert([
            'approval_id' => $approval->id,
            ...PublicColumns::forWorkspace($record->workspaceId),
            'stage_key' => $record->stageKey,
            'action_id' => $record->actionId,
            'action_type' => $record->type->value,
            'handler_key' => $record->handlerKey,
            'due_at' => Utc::toDb($record->dueAt),
            'status' => 'PENDING',
        ]);
    }

    public function findDue(DateTimeImmutable $asOf, int $limit): array
    {
        if ($limit < 1 || $limit > 1000) {
            throw new \InvalidArgumentException('Timeout batch limit must be 1..1000');
        }
        $rows = $this->db->connection()->table('approval_timeout_actions as t')
            ->join('approvals as a', 'a.id', '=', 't.approval_id')
            ->where('t.status', 'PENDING')
            ->where('t.due_at', '<=', Utc::toDb($asOf))
            ->orderBy('t.due_at')->orderBy('t.id')
            ->limit($limit)
            ->get(['t.id', 't.workspace_id', 'a.request_id', 't.stage_key', 't.action_id']);

        return $rows->map(static fn ($row): DueTimeoutAction => new DueTimeoutAction(
            (int) $row->id, (string) $row->workspace_id, (string) $row->request_id,
            (string) $row->stage_key, (string) $row->action_id,
        ))->all();
    }

    public function findForUpdate(DueTimeoutAction $due): ?array
    {
        $this->db->requireTransaction();
        // Caller must already hold the parent ApprovalRequest lock (consistent lock order).
        $row = $this->db->connection()->table('approval_timeout_actions as t')
            ->join('approvals as a', 'a.id', '=', 't.approval_id')
            ->where('t.id', $due->rowId)
            ->where('t.workspace_id', $due->workspaceId)
            ->where('a.request_id', $due->requestId)
            ->where('t.stage_key', $due->stageKey)
            ->where('t.action_id', $due->actionId)
            ->lockForUpdate()
            ->first(['t.id', 't.workspace_id', 'a.request_id', 't.stage_key', 't.action_id', 't.action_type', 't.handler_key', 't.due_at', 't.status']);
        if ($row === null) {
            return null;
        }

        return [
            'record' => new TimeoutActionRecord(
                (string) $row->workspace_id, (string) $row->request_id, (string) $row->stage_key,
                (string) $row->action_id, TimeoutActionType::from($row->action_type),
                Utc::fromDb((string) $row->due_at), $row->handler_key,
            ),
            'status' => (string) $row->status,
        ];
    }

    public function recordedActionIds(string $workspaceId, string $requestId, string $stageKey): array
    {
        $this->db->requireTransaction();

        return $this->db->connection()->table('approval_timeout_actions as t')
            ->join('approvals as a', 'a.id', '=', 't.approval_id')
            ->where('t.workspace_id', $workspaceId)
            ->where('a.request_id', $requestId)
            ->where('t.stage_key', $stageKey)
            ->whereIn('t.status', ['ENQUEUED', 'EXECUTED'])
            ->pluck('t.action_id')->all();
    }

    public function finish(DueTimeoutAction $due, string $status, DateTimeImmutable $at): void
    {
        $this->db->requireTransaction();
        if (! in_array($status, ['ENQUEUED', 'EXECUTED', 'CANCELLED'], true)) {
            throw new \InvalidArgumentException('Invalid timeout action terminal state');
        }
        $changed = $this->db->connection()->table('approval_timeout_actions')
            ->where('id', $due->rowId)->where('workspace_id', $due->workspaceId)
            ->where('status', 'PENDING')
            ->update(['status' => $status, 'processed_at' => Utc::toDb($at)]);
        if ($changed !== 1) {
            throw new DomainException('Timeout action already processed by another worker');
        }
    }

    public function finishByKey(
        string $workspaceId, string $requestId, string $stageKey, string $actionId,
        string $status, DateTimeImmutable $at
    ): void {
        $this->db->requireTransaction();
        if (! in_array($status, ['ENQUEUED', 'EXECUTED', 'CANCELLED'], true)) {
            throw new \InvalidArgumentException('Invalid timeout action terminal state');
        }
        $db = $this->db->connection();
        $approvalId = $db->table('approvals')->where('workspace_id', $workspaceId)
            ->where('request_id', $requestId)->value('id');
        if ($approvalId === null) {
            throw new DomainException('Timeout action parent missing');
        }
        $changed = $db->table('approval_timeout_actions')
            ->where('approval_id', $approvalId)->where('stage_key', $stageKey)
            ->where('action_id', $actionId)->where('status', 'PENDING')
            ->update(['status' => $status, 'processed_at' => Utc::toDb($at)]);
        if ($changed !== 1) {
            throw new DomainException('Timeout action already processed or missing');
        }
    }

    public function markExpiredStage(string $workspaceId, string $requestId, string $stageKey, DateTimeImmutable $at): void
    {
        $this->db->requireTransaction();
        $db = $this->db->connection();
        $rootId = $db->table('approvals')->where('workspace_id', $workspaceId)
            ->where('request_id', $requestId)->value('id');
        if ($rootId === null) {
            throw new DomainException('Timeout action parent not found');
        }
        // No deadline means nothing to mark; ApprovalRequest::expireStage guards that case.
        $db->table('approval_timeout_actions')->where('approval_id', $rootId)
            ->where('stage_key', $stageKey)->where('action_type', 'EXPIRE')
            ->where('status', 'PENDING')->where('due_at', '<=', Utc::toDb($at))
            ->update(['status' => 'EXECUTED', 'processed_at' => Utc::toDb($at)]);
    }

    public function cancelInactive(string $workspaceId, string $requestId, array $activeStages, DateTimeImmutable $at): void
    {
        $this->db->requireTransaction();
        $db = $this->db->connection();
        $root = $db->table('approvals')->where('workspace_id', $workspaceId)
            ->where('request_id', $requestId)->first(['id']);
        if ($root === null) {
            throw new DomainException('Approval request not found when cancelling timeout actions');
        }
        $query = $db->table('approval_timeout_actions')->where('approval_id', $root->id)
            ->where('status', 'PENDING');
        if ($activeStages !== []) {
            $query->whereNotIn('stage_key', $activeStages);
        }
        $query->update(['status' => 'CANCELLED', 'processed_at' => Utc::toDb($at)]);
    }
}
