<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use DomainException;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalNotificationAudienceRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;

/** Post-commit read model: never grants or checks approval authority. */
class EloquentApprovalNotificationAudienceRepository implements ApprovalNotificationAudienceRepository
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    public function requesterId(string $workspaceId, string $requestId): ?string
    {
        $row = $this->db->connection()->table('approvals')
            ->where('workspace_id', $workspaceId)->where('request_id', $requestId)
            ->first(['workspace_id', 'request_id', 'requester_id']);

        return $row === null || $row->workspace_id !== $workspaceId || $row->request_id !== $requestId
            ? null : (string) $row->requester_id;
    }

    public function actionablePrincipals(
        string $workspaceId,
        string $requestId,
        string $stageKey,
        string $triggerEventType,
    ): array {
        if (! in_array($triggerEventType, ['STAGE_ACTIVE', 'DECISION_RECORDED'], true)) {
            return [];
        }
        $db = $this->db->connection();
        $approval = $db->table('approvals')
            ->where('workspace_id', $workspaceId)
            ->where('request_id', $requestId)
            ->where('status', 'IN_PROGRESS')
            ->first();
        if ($approval === null || $approval->workspace_id !== $workspaceId || $approval->request_id !== $requestId) {
            return [];
        }

        $stageIsActive = $db->table('approval_stages')
            ->where('approval_id', $approval->id)
            ->where('stage_key', $stageKey)
            ->where('status', 'ACTIVE')->exists();
        if (! $stageIsActive) {
            return [];
        }

        $publishedStage = $this->publishedStage($workspaceId, $approval, $stageKey);
        $mode = $publishedStage['coordination'] ?? null;
        if (! in_array($mode, ['SEQUENTIAL', 'PARALLEL'], true)) {
            // Automated-only stages legitimately have no voting recipients.
            if ($mode === null) {
                return [];
            }
            throw new DomainException('Unsupported published stage coordination mode');
        }
        if ($mode === 'PARALLEL' && $triggerEventType !== 'STAGE_ACTIVE') {
            return []; // Parallel approvers were already notified at activation.
        }

        $slots = $db->table('approval_assignment_slots as slot')
            ->leftJoin('approval_votes as vote', static function ($join): void {
                $join->on('vote.approval_id', '=', 'slot.approval_id')
                    ->on('vote.stage_key', '=', 'slot.stage_key')
                    ->on('vote.principal_id', '=', 'slot.principal_id');
            })
            ->where('slot.approval_id', $approval->id)
            ->where('slot.stage_key', $stageKey)
            ->whereNull('vote.id')
            ->orderBy('slot.ordinal')
            ->pluck('slot.principal_id');

        $principals = array_map(static fn ($value): string => (string) $value, $slots->all());
        if ($mode === 'PARALLEL') {
            return $principals;
        }

        // For sequential stages, the next undecided slot is the ONLY actionable one.
        // A stable per-principal key deduplicates stale activation/decision events.
        return $principals === [] ? [] : [$principals[0]];
    }

    public function pendingVetoReviewers(string $workspaceId, string $requestId, string $stageKey): array
    {
        $db = $this->db->connection();
        $approval = $db->table('approvals')
            ->where('workspace_id', $workspaceId)
            ->where('request_id', $requestId)
            ->where('status', 'IN_PROGRESS')
            ->first();
        if ($approval === null || $approval->workspace_id !== $workspaceId || $approval->request_id !== $requestId || ! $db->table('approval_stages')
            ->where('approval_id', $approval->id)->where('stage_key', $stageKey)
            ->where('status', 'ACTIVE')->exists()) {
            return [];
        }
        $stage = $this->publishedStage($workspaceId, $approval, $stageKey);
        $reviewers = [];
        foreach (($stage['rejection'] ?? []) as $policy) {
            if (($policy['type'] ?? null) === 'VETO') {
                foreach (($policy['reviewer_ids'] ?? []) as $id) {
                    if (! is_string($id) || $id === '') {
                        throw new DomainException('Invalid published veto reviewer');
                    }
                    $reviewers[$id] = true;
                }
            }
        }
        if ($reviewers === []) {
            return [];
        }
        $reviewed = $db->table('approval_veto_reviews')
            ->where('approval_id', $approval->id)->where('stage_key', $stageKey)
            ->pluck('reviewer_id')->all();
        foreach ($reviewed as $id) {
            unset($reviewers[(string) $id]);
        }

        return array_keys($reviewers);
    }

    /** @return array<string,mixed> */
    private function publishedStage(string $workspaceId, object $approval, string $stageKey): array
    {
        $published = $this->db->connection()->table('approval_workflows')
            ->where('workspace_id', $workspaceId)
            ->where('workflow_key', $approval->workflow_key)
            ->where('version_id', $approval->workflow_version_id)
            ->first(['definition', 'content_hash']);
        if ($published === null) {
            throw new DomainException('Published workflow missing for approval notification');
        }
        $definition = WorkflowDefinition::fromArray(
            json_decode((string) $published->definition, true, 512, JSON_THROW_ON_ERROR)
        );
        if ($definition->workspaceId !== $workspaceId ||
            $definition->workflowKey !== (string) $approval->workflow_key ||
            $definition->versionId !== (string) $approval->workflow_version_id ||
            ! hash_equals((string) $published->content_hash, $definition->contentHash) ||
            ! hash_equals((string) $approval->workflow_hash, $definition->contentHash)) {
            throw new DomainException('Published workflow identity or hash mismatch for approval notification');
        }
        foreach ($definition->stages as $stage) {
            if (($stage['key'] ?? null) === $stageKey) {
                return $stage;
            }
        }
        throw new DomainException('Stage absent from published notification workflow');
    }

    public function exceptionReviewIsPending(string $workspaceId, string $requestId, string $stageKey): bool
    {
        return $this->db->connection()->table('approval_exception_reviews as review')
            ->join('approvals as approval', 'approval.id', '=', 'review.approval_id')
            ->join('approval_stages as stage', static function ($join): void {
                $join->on('stage.approval_id', '=', 'review.approval_id')
                    ->on('stage.stage_key', '=', 'review.stage_key');
            })
            ->where('approval.workspace_id', $workspaceId)
            ->where('approval.request_id', $requestId)
            ->where('approval.status', 'IN_PROGRESS')
            ->where('stage.status', 'ACTIVE')
            ->where('review.stage_key', $stageKey)
            ->where('review.status', 'PENDING')
            ->exists();
    }
}
