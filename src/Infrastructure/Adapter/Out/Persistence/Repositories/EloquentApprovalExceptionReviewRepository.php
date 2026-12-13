<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use DateTimeImmutable;
use DomainException;
use Tetranyble\Approval\Application\DTO\ExceptionReviewTask;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalExceptionReviewRepository;
use Tetranyble\Approval\Domain\Authorization\ExceptionReviewDecision;
use Tetranyble\Approval\Domain\Request\ApprovalExceptionReview;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\PublicColumns;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\Utc;

class EloquentApprovalExceptionReviewRepository implements ApprovalExceptionReviewRepository
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    private function rootId(string $workspaceId, string $requestId): int
    {
        $this->db->requireTransaction();
        $root = $this->db->connection()->table('approvals')
            ->where('workspace_id', $workspaceId)->where('request_id', $requestId)->lockForUpdate()->first(['id', 'workspace_id', 'request_id']);
        if ($root === null || $root->workspace_id !== $workspaceId || $root->request_id !== $requestId) {
            throw new DomainException('Exception task request missing or cross-workspace');
        }

        return (int) $root->id;
    }

    public function findForStage(string $workspaceId, string $requestId, string $stageKey): ?ExceptionReviewTask
    {
        $id = $this->rootId($workspaceId, $requestId);
        $row = $this->db->connection()->table('approval_exception_reviews')
            ->where('approval_id', $id)->where('stage_key', $stageKey)->lockForUpdate()->first();

        return $row === null ? null : $this->map($workspaceId, $requestId, $row);
    }

    public function pendingForHandler(string $workspaceId, string $handlerKey, int $limit = 50): array
    {
        if ($limit < 1 || $limit > 500) {
            throw new DomainException('Exception inbox limit must be between 1 and 500');
        }

        return $this->db->connection()->table('approval_exception_reviews as r')
            ->join('approvals as a', 'r.approval_id', '=', 'a.id')
            ->join('approval_stages as s', function ($join): void {
                $join->on('s.approval_id', '=', 'r.approval_id')
                    ->on('s.stage_key', '=', 'r.stage_key');
            })
            ->where('a.workspace_id', $workspaceId)
            ->where('a.status', 'IN_PROGRESS')
            ->where('s.status', 'ACTIVE')
            ->where('r.handler_key', $handlerKey)
            ->where('r.status', 'PENDING')
            ->orderBy('r.requested_at')
            ->orderBy('r.id')
            ->limit($limit)
            ->select(['r.*', 'a.request_id'])
            ->get()
            ->map(fn (object $row): ExceptionReviewTask => $this->map($workspaceId, (string) $row->request_id, $row))
            ->all();
    }

    private function map(string $workspaceId, string $requestId, object $row): ExceptionReviewTask
    {
        if ($row->workspace_id !== $workspaceId) {
            throw new DomainException('Exception review workspace mismatch');
        }

        return new ExceptionReviewTask(
            $workspaceId, $requestId, (string) $row->stage_key, (string) $row->handler_key,
            (string) $row->rule_key, (int) $row->rule_version,
            (string) $row->automation_reason, (string) $row->facts_hash,
            Utc::fromDb($row->requested_at), (string) $row->status,
            $row->review_id, $row->reviewer_id,
            $row->decision === null ? null : ExceptionReviewDecision::from($row->decision),
            $row->review_reason_code, Utc::fromDb($row->reviewed_at),
        );
    }

    public function ensurePending(ExceptionReviewTask $task): bool
    {
        $id = $this->rootId($task->workspaceId, $task->requestId);
        $stage = $this->db->connection()->table('approval_stages')
            ->where('approval_id', $id)->where('stage_key', $task->stageKey)->lockForUpdate()->first();
        if ($stage === null || $stage->status !== 'ACTIVE') {
            throw new DomainException('Cannot open an exception review for an inactive stage');
        }
        $existing = $this->findForStage($task->workspaceId, $task->requestId, $task->stageKey);
        if ($existing !== null) {
            $existing->assertsSameRequirement($task);
            if ($existing->status === 'CANCELLED') {
                throw new DomainException('Cancelled exception review cannot reopen');
            }

            return false;
        }
        $this->db->connection()->table('approval_exception_reviews')->insert([
            'approval_id' => $id,
            ...PublicColumns::forWorkspace($task->workspaceId),
            'stage_key' => $task->stageKey,
            'handler_key' => $task->handlerKey, 'rule_key' => $task->ruleKey,
            'rule_version' => $task->ruleVersion, 'automation_reason' => $task->automationReason,
            'facts_hash' => $task->factsHash, 'status' => 'PENDING',
            'requested_at' => Utc::toDb($task->requestedAt),
        ]);

        return true;
    }

    public function complete(string $workspaceId, string $requestId, ApprovalExceptionReview $review): void
    {
        $id = $this->rootId($workspaceId, $requestId);
        $existing = $this->findForStage($workspaceId, $requestId, $review->stageKey)
            ?? throw new DomainException('Exception review task not registered');
        if ($existing->status !== 'PENDING') {
            throw new DomainException('Exception review was already resolved');
        }
        $expected = new ExceptionReviewTask(
            $workspaceId, $requestId, $review->stageKey, $review->handlerKey,
            $review->ruleKey, $review->ruleVersion, $review->automationReason,
            $review->factsHash, $existing->requestedAt
        );
        $existing->assertsSameRequirement($expected);
        $changed = $this->db->connection()->table('approval_exception_reviews')
            ->where('approval_id', $id)->where('stage_key', $review->stageKey)
            ->where('status', 'PENDING')->update([
                'status' => $review->decision->value, 'review_id' => $review->id,
                'reviewer_id' => $review->reviewerId, 'decision' => $review->decision->value,
                'review_reason_code' => $review->reasonCode,
                'reviewed_at' => Utc::toDb($review->reviewedAt),
            ]);
        if ($changed !== 1) {
            throw new DomainException('Exception review concurrency conflict');
        }
    }

    public function cancelInactive(string $workspaceId, string $requestId, array $activeStageKeys, DateTimeImmutable $at): void
    {
        $id = $this->rootId($workspaceId, $requestId);
        $query = $this->db->connection()->table('approval_exception_reviews')
            ->where('approval_id', $id)->where('status', 'PENDING');
        if ($activeStageKeys !== []) {
            $query->whereNotIn('stage_key', $activeStageKeys);
        }
        $query->update(['status' => 'CANCELLED', 'cancelled_at' => Utc::toDb($at)]);
    }
}
