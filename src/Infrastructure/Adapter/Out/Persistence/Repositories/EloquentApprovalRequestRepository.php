<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalRequestRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ConcurrencyConflict;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\StoredApprovalRequest;
use Tetranyble\Approval\Domain\Request\ApprovalDecision;
use Tetranyble\Approval\Domain\Request\ApprovalRequestSnapshot;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Mappers\ApprovalSnapshotMapper;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\PublicColumns;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\Utc;

class EloquentApprovalRequestRepository implements ApprovalRequestRepository
{
    private DbGuard $db;

    private ApprovalSnapshotMapper $mapper;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
        $this->mapper = new ApprovalSnapshotMapper;
    }

    public function findForUpdate(string $workspaceId, string $requestId): ?StoredApprovalRequest
    {
        $this->db->requireTransaction();
        $root = $this->baseQuery()
            ->where('workspace_id', $workspaceId)
            ->where('request_id', $requestId)
            ->lockForUpdate()
            ->first();

        if ($root === null) {
            return null;
        }

        // The locked parent is the mandatory serialization boundary for
        // all compliant stage/vote writers on this approval request.
        $root->load(['stages', 'votes', 'vetoReviews', 'exceptionReviews']);

        return new StoredApprovalRequest(
            $this->mapper->fromDatabase($root),
            (int) $root->storage_version,
        );
    }

    public function insert(ApprovalRequestSnapshot $snapshot): int
    {
        $this->db->requireTransaction();
        $attributes = [
            ...$this->mapper->rootAttributes($snapshot),
            ...PublicColumns::forWorkspace($snapshot->identity->workspaceId),
        ];
        $attributes['storage_version'] = 1;
        $attributes['created_at'] = Utc::toDb($snapshot->lastChangedAt);
        $attributes['updated_at'] = Utc::toDb($snapshot->lastChangedAt);

        try {
            $approvalId = (int) $this->db->connection()->table('approvals')->insertGetId($attributes);
        } catch (QueryException $exception) {
            if ($this->isUniqueConflict($exception)) {
                throw new ConcurrencyConflict('Approval request already exists', previous: $exception);
            }
            throw $exception;
        }

        foreach (array_keys($snapshot->stageStates) as $key) {
            $this->db->connection()->table('approval_stages')->insert([
                'approval_id' => $approvalId,
                ...PublicColumns::forWorkspace($snapshot->identity->workspaceId),
                ...$this->mapper->stageAttributes($snapshot, $key),
            ]);
        }

        foreach ($snapshot->decisions as $decision) {
            $this->db->connection()->table('approval_votes')->insert([
                'approval_id' => $approvalId,
                ...PublicColumns::forWorkspace($snapshot->identity->workspaceId),
                ...$this->mapper->voteAttributes($decision),
            ]);
        }

        foreach ($snapshot->vetoReviews as $review) {
            $this->db->connection()->table('approval_veto_reviews')->insert([
                'approval_id' => $approvalId,
                ...PublicColumns::forWorkspace($snapshot->identity->workspaceId),
                ...$this->mapper->vetoAttributes($review),
            ]);
        }

        return 1;
    }

    public function update(ApprovalRequestSnapshot $snapshot, int $expectedStorageVersion): int
    {
        $this->db->requireTransaction();
        if ($expectedStorageVersion < 1) {
            throw new DomainException('Expected storage version must be positive');
        }

        $identity = $snapshot->identity;
        $root = $this->baseQuery()
            ->where('workspace_id', $identity->workspaceId)
            ->where('request_id', $identity->id)
            ->lockForUpdate()
            ->first();

        if ($root === null || (int) $root->storage_version !== $expectedStorageVersion) {
            throw new ConcurrencyConflict('Approval version changed or request is missing');
        }

        $immutable = [
            'workflow_key' => $identity->workflowKey,
            'workflow_version_id' => $identity->workflowVersionId,
            'workflow_hash' => $snapshot->workflowContentHash,
            'subject_type' => $identity->subjectType,
            'subject_id' => $identity->subjectId,
            'requester_id' => $identity->requesterId,
            'maker_id' => $identity->makerId,
        ];
        foreach ($immutable as $column => $expected) {
            if ((string) $root->{$column} !== $expected) {
                throw new DomainException("Cannot change immutable approval identity: {$column}");
            }
        }

        $oldFacts = $root->routing_facts;
        $newFacts = $snapshot->routingFacts->all();
        ksort($oldFacts, SORT_STRING);
        ksort($newFacts, SORT_STRING);
        if ($oldFacts !== $newFacts) {
            throw new DomainException('Frozen routing facts cannot change');
        }
        if ($snapshot->domainRevision <= (int) $root->domain_revision) {
            throw new DomainException('Snapshot must advance domain revision');
        }
        if (Utc::toDb($snapshot->lastChangedAt) < (string) $root->getRawOriginal('last_changed_at')) {
            throw new DomainException('Snapshot timestamp cannot move backwards');
        }

        $storedStages = $this->db->connection()->table('approval_stages')
            ->where('approval_id', $root->id)->pluck('stage_key')->all();
        $incomingStages = array_keys($snapshot->stageStates);
        sort($storedStages, SORT_STRING);
        sort($incomingStages, SORT_STRING);
        if ($storedStages !== $incomingStages) {
            throw new DomainException('Stage set cannot change after submission');
        }

        // Fail closed if the candidate snapshot omits or alters any committed vote.
        $existingVotes = $this->db->connection()->table('approval_votes')
            ->where('approval_id', $root->id)->get()->keyBy('decision_id');
        $incoming = [];
        foreach ($snapshot->decisions as $decision) {
            if (isset($incoming[$decision->id])) {
                throw new DomainException('Duplicate incoming decision ID');
            }
            $incoming[$decision->id] = $decision;
        }
        foreach ($existingVotes as $id => $storedVote) {
            $candidate = $incoming[$id] ?? null;
            if ($candidate === null || ! $this->sameVote($storedVote, $candidate)) {
                throw new DomainException('Committed decision cannot be removed or altered');
            }
        }

        // Exception decisions must be persisted through the exception repository
        // inside this same transaction; reject missing or altered immutable evidence.
        $storedReviews = $this->db->connection()->table('approval_exception_reviews')
            ->where('approval_id', $root->id)
            ->whereIn('status', ['ALLOW', 'DENY'])->get()->keyBy('stage_key');
        $candidateReviews = [];
        foreach ($snapshot->exceptionReviews as $review) {
            if (isset($candidateReviews[$review->stageKey])) {
                throw new DomainException('Duplicate exception review stage');
            }
            $candidateReviews[$review->stageKey] = $review;
        }
        if (count($candidateReviews) !== $storedReviews->count()) {
            throw new DomainException('Exception review must be persisted with the same aggregate transaction');
        }
        foreach ($storedReviews as $stageKey => $row) {
            $review = $candidateReviews[$stageKey] ?? null;
            if ($review === null ||
                $row->review_id !== $review->id || $row->reviewer_id !== $review->reviewerId ||
                $row->handler_key !== $review->handlerKey || $row->rule_key !== $review->ruleKey ||
                (int) $row->rule_version !== $review->ruleVersion ||
                $row->automation_reason !== $review->automationReason ||
                $row->facts_hash !== $review->factsHash || $row->decision !== $review->decision->value ||
                $row->review_reason_code !== $review->reasonCode ||
                Utc::fromDb($row->reviewed_at) != $review->reviewedAt) {
                throw new DomainException('Committed exception evidence cannot be altered or removed');
            }
        }

        // Committed veto reviews are immutable; only additional reviewers may be appended.
        $storedVetos = $this->db->connection()->table('approval_veto_reviews')
            ->where('approval_id', $root->id)->get()->keyBy('review_id');
        $incomingVetos = [];
        $reviewerKeys = [];
        foreach ($snapshot->vetoReviews as $review) {
            $key = $review->stageKey.':'.$review->reviewerId;
            if (isset($incomingVetos[$review->id]) || isset($reviewerKeys[$key])) {
                throw new DomainException('Duplicate veto review evidence');
            }
            $incomingVetos[$review->id] = $review;
            $reviewerKeys[$key] = true;
        }
        foreach ($storedVetos as $id => $row) {
            $review = $incomingVetos[$id] ?? null;
            if ($review === null) {
                throw new DomainException('Committed veto evidence cannot be removed');
            }
            foreach ($this->mapper->vetoAttributes($review) as $column => $value) {
                if ($column === 'reviewed_at') {
                    if (Utc::fromDb($row->{$column}) != $review->reviewedAt) {
                        throw new DomainException('Veto review timestamp cannot be changed');
                    }
                } elseif (($row->{$column} ?? null) !== $value) {
                    throw new DomainException('Committed veto evidence cannot be modified');
                }
            }
        }

        $attributes = $this->mapper->rootAttributes($snapshot);
        $updated = $this->db->connection()->table('approvals')
            ->where('id', $root->id)
            ->where('storage_version', $expectedStorageVersion)
            ->update([
                'status' => $attributes['status'],
                'domain_revision' => $attributes['domain_revision'],
                'last_changed_at' => $attributes['last_changed_at'],
                'updated_at' => $attributes['last_changed_at'],
                'storage_version' => $expectedStorageVersion + 1,
            ]);
        if ($updated !== 1) {
            throw new ConcurrencyConflict('Approval compare-and-swap failed');
        }

        foreach (array_keys($snapshot->stageStates) as $stageKey) {
            $updated = $this->db->connection()->table('approval_stages')
                ->where('approval_id', $root->id)
                ->where('stage_key', $stageKey)
                ->update($this->mapper->stageAttributes($snapshot, $stageKey));
            // Database engines may report 0 for unchanged rows; stage-set verification
            // above already ensures that every row exists.
        }

        foreach ($snapshot->decisions as $decision) {
            if (! isset($existingVotes[$decision->id])) {
                $this->db->connection()->table('approval_votes')->insert([
                    'approval_id' => $root->id,
                    ...PublicColumns::forWorkspace($snapshot->identity->workspaceId),
                    ...$this->mapper->voteAttributes($decision),
                ]);
            }
        }

        foreach ($snapshot->vetoReviews as $review) {
            if (! isset($storedVetos[$review->id])) {
                $this->db->connection()->table('approval_veto_reviews')->insert([
                    'approval_id' => $root->id,
                    ...PublicColumns::forWorkspace($snapshot->identity->workspaceId),
                    ...$this->mapper->vetoAttributes($review),
                ]);
            }
        }

        return $expectedStorageVersion + 1;
    }

    private function baseQuery(): Builder
    {
        $model = new Approval;
        $model->setConnection($this->db->connectionName());

        return $model->newQuery();
    }

    private function sameVote(object $stored, ApprovalDecision $decision): bool
    {
        $expected = $this->mapper->voteAttributes($decision);
        foreach ($expected as $column => $value) {
            if ((string) ($stored->{$column} ?? '') !== (string) ($value ?? '')) {
                return false;
            }
        }

        return true;
    }

    private function isUniqueConflict(QueryException $exception): bool
    {
        $code = (string) ($exception->errorInfo[0] ?? '');
        $native = (int) ($exception->errorInfo[1] ?? 0);

        return $code === '23505' || ($code === '23000' && $native === 1062)
            || ($code === '23000' && $native === 19);
    }
}
