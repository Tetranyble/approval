<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Mappers;

use DomainException;
use Tetranyble\Approval\Domain\Authorization\ExceptionReviewDecision;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\Delegation\DelegationMode;
use Tetranyble\Approval\Domain\Rejection\VetoReview;
use Tetranyble\Approval\Domain\Request\ApprovalDecision;
use Tetranyble\Approval\Domain\Request\ApprovalExceptionReview;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;
use Tetranyble\Approval\Domain\Request\ApprovalRequestSnapshot;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;
use Tetranyble\Approval\Domain\Request\ApprovalVetoReview;
use Tetranyble\Approval\Domain\Routing\RoutingFacts;
use Tetranyble\Approval\Domain\Routing\StageState;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\Utc;

class ApprovalSnapshotMapper
{
    public function fromDatabase(Approval $root): ApprovalRequestSnapshot
    {
        if (! $root->relationLoaded('stages') || ! $root->relationLoaded('votes') || ! $root->relationLoaded('vetoReviews') || ! $root->relationLoaded('exceptionReviews')) {
            throw new DomainException('Snapshot projections must be loaded together');
        }

        foreach (['stages', 'votes', 'vetoReviews', 'exceptionReviews'] as $relation) {
            foreach ($root->getRelation($relation) as $row) {
                if ($row->workspace_id !== $root->workspace_id) {
                    throw new DomainException('Approval snapshot contains foreign workspace evidence');
                }
            }
        }

        $states = [];
        $activated = [];
        $expiry = [];
        foreach ($root->stages->sortBy('id') as $row) {
            $key = (string) $row->stage_key;
            $states[$key] = StageState::from((string) $row->status);
            if (($at = Utc::fromDb($row->getRawOriginal('activated_at'))) !== null) {
                $activated[$key] = $at;
            }
            if (($at = Utc::fromDb($row->getRawOriginal('expiry_at'))) !== null) {
                $expiry[$key] = $at;
            }
        }

        $decisions = [];
        foreach ($root->votes->sortBy('id') as $row) {
            $decisions[] = new ApprovalDecision(
                id: (string) $row->decision_id,
                stageKey: (string) $row->stage_key,
                principalId: (string) $row->principal_id,
                actorId: (string) $row->actor_id,
                vote: Vote::from((string) $row->vote),
                decidedAt: Utc::fromDb($row->getRawOriginal('decided_at')),
                delegationEvidenceId: $row->delegation_evidence_id,
                delegationMode: $row->delegation_mode === null
                    ? null : DelegationMode::from($row->delegation_mode),
                reasonCode: $row->reason_code,
                retainedFromDecisionId: $row->retained_from_decision_id,
                originalDecidedAt: Utc::fromDb($row->getRawOriginal('original_decided_at')),
                automatic: (bool) $row->automatic,
            );
        }

        $vetoReviews = [];
        foreach ($root->vetoReviews->sortBy('id') as $row) {
            $vetoReviews[] = new ApprovalVetoReview(
                id: (string) $row->review_id,
                stageKey: (string) $row->stage_key,
                reviewerId: (string) $row->reviewer_id,
                decision: VetoReview::from((string) $row->decision),
                reviewedAt: Utc::fromDb($row->getRawOriginal('reviewed_at')),
                reasonCode: $row->reason_code,
            );
        }

        $exceptionReviews = [];
        foreach ($root->exceptionReviews as $row) {
            if (! in_array($row->status, ['ALLOW', 'DENY'], true)) {
                continue;
            }
            $exceptionReviews[] = new ApprovalExceptionReview(
                id: (string) $row->review_id,
                stageKey: (string) $row->stage_key,
                handlerKey: (string) $row->handler_key,
                ruleKey: (string) $row->rule_key,
                ruleVersion: (int) $row->rule_version,
                automationReason: (string) $row->automation_reason,
                factsHash: (string) $row->facts_hash,
                reviewerId: (string) $row->reviewer_id,
                decision: ExceptionReviewDecision::from((string) $row->decision),
                reviewedAt: Utc::fromDb($row->getRawOriginal('reviewed_at')),
                reasonCode: (string) $row->review_reason_code,
            );
        }

        return new ApprovalRequestSnapshot(
            identity: new ApprovalRequestIdentity(
                id: (string) $root->request_id,
                workspaceId: (string) $root->workspace_id,
                workflowKey: (string) $root->workflow_key,
                workflowVersionId: (string) $root->workflow_version_id,
                subjectType: (string) $root->subject_type,
                subjectId: (string) $root->subject_id,
                requesterId: (string) $root->requester_id,
                makerId: (string) $root->maker_id,
                predecessorId: $root->predecessor_request_id,
                signatureFingerprint: $root->signature_fingerprint,
            ),
            workflowContentHash: (string) $root->workflow_hash,
            routingFacts: new RoutingFacts($root->routing_facts),
            status: ApprovalRequestStatus::from((string) $root->status),
            stageStates: $states,
            activatedAt: $activated,
            expiryAt: $expiry,
            decisions: $decisions,
            exceptionReviews: $exceptionReviews,
            vetoReviews: $vetoReviews,
            domainRevision: (int) $root->domain_revision,
            lastChangedAt: Utc::fromDb($root->getRawOriginal('last_changed_at')),
        );
    }

    public function rootAttributes(ApprovalRequestSnapshot $snapshot): array
    {
        $id = $snapshot->identity;

        return [
            'workspace_id' => $id->workspaceId,
            'request_id' => $id->id,
            'predecessor_request_id' => $id->predecessorId,
            'signature_fingerprint' => $id->signatureFingerprint,
            'workflow_key' => $id->workflowKey,
            'workflow_version_id' => $id->workflowVersionId,
            'workflow_hash' => $snapshot->workflowContentHash,
            'subject_type' => $id->subjectType,
            'subject_id' => $id->subjectId,
            'requester_id' => $id->requesterId,
            'maker_id' => $id->makerId,
            'status' => $snapshot->status->value,
            'routing_facts' => json_encode($snapshot->routingFacts->all(), JSON_THROW_ON_ERROR),
            'domain_revision' => $snapshot->domainRevision,
            'last_changed_at' => Utc::toDb($snapshot->lastChangedAt),
        ];
    }

    public function stageAttributes(ApprovalRequestSnapshot $snapshot, string $stageKey): array
    {
        return [
            'stage_key' => $stageKey,
            'status' => $snapshot->stageStates[$stageKey]->value,
            'activated_at' => isset($snapshot->activatedAt[$stageKey])
                ? Utc::toDb($snapshot->activatedAt[$stageKey]) : null,
            'expiry_at' => isset($snapshot->expiryAt[$stageKey])
                ? Utc::toDb($snapshot->expiryAt[$stageKey]) : null,
        ];
    }

    public function vetoAttributes(ApprovalVetoReview $review): array
    {
        return [
            'stage_key' => $review->stageKey,
            'review_id' => $review->id,
            'reviewer_id' => $review->reviewerId,
            'decision' => $review->decision->value,
            'reviewed_at' => Utc::toDb($review->reviewedAt),
            'reason_code' => $review->reasonCode,
        ];
    }

    public function voteAttributes(ApprovalDecision $decision): array
    {
        return [
            'stage_key' => $decision->stageKey,
            'decision_id' => $decision->id,
            'principal_id' => $decision->principalId,
            'actor_id' => $decision->actorId,
            'vote' => $decision->vote->value,
            'decided_at' => Utc::toDb($decision->decidedAt),
            'delegation_evidence_id' => $decision->delegationEvidenceId,
            'delegation_mode' => $decision->delegationMode?->value,
            'reason_code' => $decision->reasonCode,
            'retained_from_decision_id' => $decision->retainedFromDecisionId,
            'original_decided_at' => $decision->originalDecidedAt === null ? null : Utc::toDb($decision->originalDecidedAt),
            'automatic' => $decision->automatic,
        ];
    }
}
