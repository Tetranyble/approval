<?php

namespace Tetranyble\Approval\Application\Services;

use DomainException;
use Tetranyble\Approval\Application\Configuration\ApprovalRequestReconstitutor;
use Tetranyble\Approval\Application\Configuration\WorkflowCompiler;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalOutbox;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalRequestRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalTimeoutActionRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalTransactionManager;
use Tetranyble\Approval\Application\Port\Out\Persistence\PublishedWorkflowRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\DueTimeoutAction;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\OutboxMessage;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;
use Tetranyble\Approval\Domain\Routing\StageState;
use Tetranyble\Approval\Domain\Timeout\TimeoutActionType;
use Tetranyble\Approval\Domain\Timeout\TimeoutContext;
use Tetranyble\Approval\Domain\Timeout\TimeoutPlanner;
use Throwable;

/**
 * Durable timer planner/executor. External notifications are NEVER sent inside the transaction.
 * Batch scans are advisory: every item is rechecked under the locked ApprovalRequest row.
 */
readonly class ApprovalTimeoutProcessor
{
    public function __construct(
        private ApprovalTransactionManager $transactions,
        private ApprovalRequestRepository $requests,
        private PublishedWorkflowRepository $workflows,
        private WorkflowCompiler $compiler,
        private ApprovalRequestReconstitutor $reconstitutor,
        private ApprovalTimeoutActionRepository $actions,
        private ApprovalTimeoutRegistrar $registrar,
        private ApprovalOutbox $outbox,
        private ApprovalEventPersister $events,
        private ApprovalClock $clock,
        private TimeoutPlanner $planner = new TimeoutPlanner,
        private ?ApprovalExceptionReviewRegistrar $exceptionReviews = null,
    ) {}

    /** @return array{processed:int, expired:int, enqueued:int, cancelled:int, errors:array<int,string>} */
    public function processDue(int $limit = 100): array
    {
        $report = ['processed' => 0, 'expired' => 0, 'enqueued' => 0, 'cancelled' => 0, 'errors' => []];
        $due = $this->actions->findDue($this->clock->now(), $limit);
        foreach ($due as $action) {
            try {
                $result = $this->transactions->transaction(fn (): array => $this->processOne($action));
                foreach (['processed', 'expired', 'enqueued', 'cancelled'] as $field) {
                    $report[$field] += $result[$field];
                }
            } catch (Throwable $exception) {
                // Transaction has rolled back. The PENDING action is safely retryable.
                $report['errors'][$action->rowId] = $exception->getMessage();
            }
        }

        return $report;
    }

    /** @return array{processed:int, expired:int, enqueued:int, cancelled:int} */
    private function processOne(DueTimeoutAction $due): array
    {
        $result = ['processed' => 0, 'expired' => 0, 'enqueued' => 0, 'cancelled' => 0];
        $stored = $this->requests->findForUpdate($due->workspaceId, $due->requestId);
        if ($stored === null) {
            throw new DomainException('Timeout action references missing request');
        }
        $item = $this->actions->findForUpdate($due);
        if ($item === null || $item['status'] !== 'PENDING') {
            return $result;
        }
        $now = $this->clock->now();
        if ($now < $item['record']->dueAt) {
            return $result;
        }
        $identity = $stored->snapshot->identity;
        $published = $this->workflows->findPublished(
            $due->workspaceId, $identity->workflowKey, $identity->workflowVersionId
        ) ?? throw new DomainException('Pinned published workflow missing');
        $workflow = $this->compiler->compile($published->definition);
        $request = $this->reconstitutor->restore($workflow, $stored->snapshot);
        $stageState = $request->stageState($due->stageKey);
        if ($request->status() !== ApprovalRequestStatus::IN_PROGRESS || $stageState !== StageState::ACTIVE) {
            $this->actions->finish($due, 'CANCELLED', $now);
            $result['processed']++;
            $result['cancelled']++;

            return $result;
        }
        $activatedAt = $request->stageActivatedAt($due->stageKey)
            ?? throw new DomainException('Active stage is missing activation time');
        $policy = $workflow->stage($due->stageKey)->timeout;
        $plan = $this->planner->plan($policy, new TimeoutContext(
            $request->stageInstanceId($due->stageKey),
            $stageState, $activatedAt, $now,
            $this->actions->recordedActionIds($due->workspaceId, $due->requestId, $due->stageKey),
        ));
        if ($plan->hasExpiry()) {
            $expiry = array_values(array_filter($plan->actions,
                static fn ($i): bool => $i->type === TimeoutActionType::EXPIRE))[0];
            $request->expireStage($due->stageKey, $now);
            $this->requests->update($request->snapshot(), $stored->storageVersion);
            $this->actions->finishByKey(
                $due->workspaceId, $due->requestId, $due->stageKey, $expiry->actionId, 'EXECUTED', $now
            );
            $this->registrar->synchronize($request, $workflow, $now);
            $this->exceptionReviews?->synchronize($request, $workflow, $now);
            $this->events->persist($request);
            $result['expired']++;
            $result['processed']++;

            return $result;
        }
        foreach ($plan->actions as $intent) {
            if ($intent->type === TimeoutActionType::EXPIRE) {
                throw new DomainException('Unreachable expiry branch');
            }
            $idempotency = 'approval:timeout:'.hash('sha256',
                $due->workspaceId.':'.$due->requestId.':'.$due->stageKey.':'.$intent->actionId);
            $payload = [
                'workspace_id' => $due->workspaceId,
                'request_id' => $due->requestId,
                'stage_key' => $due->stageKey,
                'action_id' => $intent->actionId,
                'type' => $intent->type->value,
                'due_at' => $intent->dueAt->format('Y-m-d\TH:i:s.uP'),
                'handler_key' => $intent->handlerKey,
                'idempotency_key' => $idempotency,
            ];
            $this->outbox->append(new OutboxMessage(
                id: hash('sha256', $due->workspaceId.':'.$idempotency),
                workspaceId: $due->workspaceId,
                aggregateId: $due->requestId,
                eventType: 'APPROVAL_TIMEOUT_'.$intent->type->value,
                idempotencyKey: $idempotency,
                payload: $payload,
                occurredAt: $now,
            ));
            $this->actions->finishByKey(
                $due->workspaceId, $due->requestId, $due->stageKey, $intent->actionId, 'ENQUEUED', $now
            );
            $result['enqueued']++;
            $result['processed']++;
        }

        return $result;
    }
}
