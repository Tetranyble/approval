<?php

namespace Tetranyble\Approval\Application\Services;

use DomainException;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalAuditJournal;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalOutbox;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\AuditEntry;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\OutboxMessage;
use Tetranyble\Approval\Domain\Request\ApprovalDecisionRecorded;
use Tetranyble\Approval\Domain\Request\ApprovalDomainEvent;
use Tetranyble\Approval\Domain\Request\ApprovalExceptionReviewRecorded;
use Tetranyble\Approval\Domain\Request\ApprovalRequest;
use Tetranyble\Approval\Domain\Request\ApprovalVetoReviewRecorded;

/** Writes audit and outbox rows inside the same transaction as the aggregate. */
class ApprovalEventPersister
{
    public function __construct(
        private ApprovalAuditJournal $audits,
        private ApprovalOutbox $outbox,
    ) {}

    public function persist(ApprovalRequest $request): void
    {
        $events = $request->uncommittedEvents();
        $sequence = $request->revision() - count($events) + 1;
        $workspace = $request->identity->workspaceId;
        $requestId = $request->identity->id;

        foreach ($events as $event) {
            if ($event instanceof ApprovalDecisionRecorded) {
                $type = $event->type;
                $at = $event->occurredAt;
                $payload = [
                    'decision_id' => $event->decisionId,
                    'stage_key' => $event->stageKey,
                    'principal_id' => $event->principalId,
                    'actor_id' => $event->actorId,
                    'vote' => $event->vote->value,
                    'delegation_evidence_id' => $event->delegationEvidenceId,
                    'delegation_mode' => $event->delegationMode?->value,
                    'reason_code' => $event->reasonCode,
                    'automatic' => $event->automatic,
                    'retained_from_decision_id' => $event->retainedFromDecisionId,
                    'original_decided_at' => $event->originalDecidedAt?->format('Y-m-d\TH:i:s.uP'),
                ];
            } elseif ($event instanceof ApprovalExceptionReviewRecorded) {
                $type = $event->type;
                $at = $event->occurredAt;
                $payload = [
                    'review_id' => $event->reviewId,
                    'stage_key' => $event->stageKey,
                    'reviewer_id' => $event->reviewerId,
                    'handler_key' => $event->handlerKey,
                    'rule_key' => $event->ruleKey,
                    'rule_version' => $event->ruleVersion,
                    'automation_reason' => $event->automationReason,
                    'facts_hash' => $event->factsHash,
                    'decision' => $event->decision->value,
                    'reason_code' => $event->reasonCode,
                ];
            } elseif ($event instanceof ApprovalVetoReviewRecorded) {
                $type = $event->type;
                $at = $event->occurredAt;
                $payload = [
                    'review_id' => $event->reviewId,
                    'stage_key' => $event->stageKey,
                    'reviewer_id' => $event->reviewerId,
                    'decision' => $event->decision->value,
                    'reason_code' => $event->reasonCode,
                ];
            } elseif ($event instanceof ApprovalDomainEvent) {
                $type = $event->type;
                $at = $event->occurredAt;
                $payload = [
                    'stage_key' => $event->stageKey,
                    'reason_code' => $event->reasonCode,
                    'actor_id' => $event->actorId,
                    'comment' => $event->comment,
                    'predecessor_request_id' => $request->identity->predecessorId,
                ];
            } else {
                throw new DomainException('Unsupported domain event type');
            }

            $payload = ['request_id' => $requestId, 'sequence' => $sequence] + $payload;
            $this->audits->append(new AuditEntry(
                $workspace, $requestId, $sequence, $type, $at, $payload
            ));
            $idempotency = "approval:{$requestId}:event:{$sequence}";
            $this->outbox->append(new OutboxMessage(
                id: hash('sha256', "{$workspace}:{$idempotency}"),
                workspaceId: $workspace,
                aggregateId: $requestId,
                eventType: $type,
                idempotencyKey: $idempotency,
                payload: $payload,
                occurredAt: $at,
            ));
            $sequence++;
        }
    }
}
