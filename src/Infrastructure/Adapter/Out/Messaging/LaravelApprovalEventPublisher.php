<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging;

use DomainException;
use Illuminate\Contracts\Events\Dispatcher;
use Tetranyble\Approval\Application\DTO\ApprovalOutboxEvent;
use Tetranyble\Approval\Application\Port\Out\ApprovalEventPublisher;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalNotificationAudienceRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalPublicIdRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\ApprovalActionRequired;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\ApprovalExceptionReviewRequired;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\ApprovalLifecyclePublished;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\ApprovalVetoReviewRequired;

/**
 * Opt-in Laravel event transport. The host must register a lifecycle listener.
 * Host listeners must be durable/idempotent: an outbox crash can replay events.
 * Dispatch occurs after commit via the general outbox worker, never in the write transaction.
 */
readonly class LaravelApprovalEventPublisher implements ApprovalEventPublisher
{
    public function __construct(
        private Dispatcher $events,
        private ApprovalPublicIdRepository $ids,
        private ApprovalNotificationAudienceRepository $audiences,
    ) {}

    public function publish(ApprovalOutboxEvent $event): void
    {
        // Do not acknowledge/lose events for an application without a subscriber.
        if (! $this->events->hasListeners(ApprovalLifecyclePublished::class)) {
            throw new DomainException(
                'Register an ApprovalLifecyclePublished listener before enabling the Laravel approval event bridge'
            );
        }

        $approvalUuid = $this->ids->publicRequestUuid($event->workspaceId, $event->aggregateId);
        if ($approvalUuid === null) {
            throw new DomainException('Cannot publish an approval event without its public ULID');
        }

        $context = [];
        foreach (['vote', 'decision', 'actor_id', 'principal_id', 'reviewer_id', 'reason_code', 'handler_key', 'comment', 'original_decided_at'] as $key) {
            $value = $event->payload[$key] ?? null;
            if (is_string($value) && $value !== '') {
                $context[$key] = $value;
            }
        }
        if (($event->payload['automatic'] ?? false) === true) {
            $context['automatic'] = 'true';
        }
        if (is_string($event->payload['retained_from_decision_id'] ?? null)) {
            $context['retained'] = 'true';
        }
        $predecessor = $event->payload['predecessor_request_id'] ?? null;
        if (is_string($predecessor) && $predecessor !== '') {
            $context['predecessor_uuid'] = $this->ids->publicRequestUuid($event->workspaceId, $predecessor);
        }
        $stageKey = $event->payload['stage_key'] ?? null;
        $stageKey = is_string($stageKey) ? $stageKey : null;

        $this->events->dispatch(new ApprovalLifecyclePublished(
            $event->workspaceId,
            $approvalUuid,
            $event->eventType,
            $event->idempotencyKey,
            $event->occurredAt,
            $stageKey,
            $this->audiences->requesterId($event->workspaceId, $event->aggregateId),
            $context,
        ));

        if (in_array($event->eventType, ['STAGE_ACTIVE', 'DECISION_RECORDED'], true) && $stageKey !== null &&
            $this->events->hasListeners(ApprovalActionRequired::class)) {
            foreach ($this->audiences->actionablePrincipals($event->workspaceId, $event->aggregateId, $stageKey, $event->eventType) as $principalId) {
                $this->events->dispatch(new ApprovalActionRequired(
                    $event->workspaceId,
                    $approvalUuid,
                    $stageKey,
                    $principalId,
                    'approval:action:'.hash('sha256', $event->workspaceId.':'.$approvalUuid.':'.$stageKey.':'.$principalId),
                    $event->occurredAt,
                ));
            }
        }

        if ($event->eventType === 'STAGE_ACTIVE' && $stageKey !== null &&
            $this->events->hasListeners(ApprovalVetoReviewRequired::class)) {
            foreach ($this->audiences->pendingVetoReviewers($event->workspaceId, $event->aggregateId, $stageKey) as $reviewerId) {
                $this->events->dispatch(new ApprovalVetoReviewRequired(
                    $event->workspaceId,
                    $approvalUuid,
                    $stageKey,
                    $reviewerId,
                    'approval:veto:'.hash('sha256', $event->workspaceId.':'.$approvalUuid.':'.$stageKey.':'.$reviewerId),
                    $event->occurredAt,
                ));
            }
        }

        if ($event->eventType === 'APPROVAL_EXCEPTION_REVIEW_REQUIRED' && $stageKey !== null &&
            $this->events->hasListeners(ApprovalExceptionReviewRequired::class) &&
            $this->audiences->exceptionReviewIsPending($event->workspaceId, $event->aggregateId, $stageKey)) {
            $handlerKey = $event->payload['handler_key'] ?? null;
            if (! is_string($handlerKey) || $handlerKey === '') {
                throw new DomainException('Exception review event is missing handler key');
            }
            $this->events->dispatch(new ApprovalExceptionReviewRequired(
                $event->workspaceId, $approvalUuid, $stageKey, $handlerKey,
                $event->idempotencyKey, $event->occurredAt,
            ));
        }
    }
}
