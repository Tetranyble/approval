<?php

namespace Tetranyble\Approval\Application\Services;

use DateTimeImmutable;
use DomainException;
use Tetranyble\Approval\Application\Configuration\CompiledStage;
use Tetranyble\Approval\Application\Configuration\CompiledWorkflow;
use Tetranyble\Approval\Application\DTO\ExceptionReviewTask;
use Tetranyble\Approval\Application\DTO\StageData;
use Tetranyble\Approval\Application\Port\Out\ApprovalRuntimeProvider;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalExceptionReviewRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalOutbox;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\OutboxMessage;
use Tetranyble\Approval\Domain\Authorization\AuthorizationMode;
use Tetranyble\Approval\Domain\Authorization\AutomatedOutcome;
use Tetranyble\Approval\Domain\Request\ApprovalRequest;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;
use Tetranyble\Approval\Domain\Routing\StageState;

/** Creates one durable exception task and outbox notification per stage. No external side effects. */
readonly class ApprovalExceptionReviewRegistrar
{
    public function __construct(
        private ApprovalExceptionReviewRepository $reviews,
        private ApprovalOutbox $outbox,
        private ApprovalStageEvaluator $evaluator,
        private ApprovalRuntimeProvider $runtime,
    ) {}

    public function expectedTask(ApprovalRequest $request, CompiledStage $stage, StageData $facts, DateTimeImmutable $at): ?ExceptionReviewTask
    {
        if ($stage->authorization->mode === AuthorizationMode::MANUAL) {
            return null;
        }
        $evaluated = $this->evaluator->automatedEvaluation($stage, $facts);
        if ($evaluated->outcome !== AutomatedOutcome::REVIEW) {
            return null;
        }
        if ($stage->reviewHandler === null) {
            throw new DomainException('Automated REVIEW must have a registered handler');
        }

        return new ExceptionReviewTask(
            $request->identity->workspaceId, $request->identity->id, $stage->key,
            $stage->reviewHandler, $stage->authorization->ruleKey,
            $stage->authorization->ruleVersion, $evaluated->reasonCode,
            ExceptionReviewFingerprint::hash($facts->automationFacts), $at,
        );
    }

    public function assertUnchanged(ApprovalRequest $request, CompiledStage $stage, StageData $facts, DateTimeImmutable $at): void
    {
        if ($stage->authorization->mode === AuthorizationMode::MANUAL) {
            return;
        }
        $previous = $this->reviews->findForStage($request->identity->workspaceId, $request->identity->id, $stage->key);
        if ($previous === null) {
            return;
        }
        $current = $this->expectedTask($request, $stage, $facts, $at);
        if ($current === null) {
            throw new DomainException('Automated rule or protected facts changed after review request; reauthorization required');
        }
        $previous->assertsSameRequirement($current);
    }

    public function synchronize(ApprovalRequest $request, CompiledWorkflow $workflow, DateTimeImmutable $at): void
    {
        $active = [];
        if ($request->status() === ApprovalRequestStatus::IN_PROGRESS) {
            foreach ($request->stageStates() as $key => $status) {
                if ($status !== StageState::ACTIVE) {
                    continue;
                }
                $active[] = $key;
                $stage = $workflow->stage($key);
                if ($stage->authorization->mode === AuthorizationMode::MANUAL) {
                    continue;
                }
                $facts = $this->runtime->stage($request->identity, $key, $at);
                if ($facts->directory->workspaceId !== $request->identity->workspaceId) {
                    throw new DomainException('Exception stage runtime workspace mismatch');
                }
                $expected = $this->expectedTask($request, $stage, $facts, $at);
                $prior = $this->reviews->findForStage($request->identity->workspaceId, $request->identity->id, $key);
                if ($prior !== null) {
                    if ($expected === null) {
                        throw new DomainException('Review requirements changed while task is active');
                    }
                    $prior->assertsSameRequirement($expected);

                    continue;
                }
                if ($expected === null) {
                    continue;
                }
                if ($this->reviews->ensurePending($expected)) {
                    $idempotency = "approval:exception:{$request->identity->id}:{$key}:required";
                    $this->outbox->append(new OutboxMessage(
                        hash('sha256', $request->identity->workspaceId.':'.$idempotency),
                        $request->identity->workspaceId,
                        $request->identity->id,
                        'APPROVAL_EXCEPTION_REVIEW_REQUIRED',
                        $idempotency,
                        [
                            'workspace_id' => $request->identity->workspaceId,
                            'request_id' => $request->identity->id,
                            'stage_key' => $key,
                            'handler_key' => $expected->handlerKey,
                            'rule_key' => $expected->ruleKey,
                            'rule_version' => $expected->ruleVersion,
                            'reason_code' => $expected->automationReason,
                            'facts_hash' => $expected->factsHash,
                        ],
                        $at,
                    ));
                }
            }
        }
        $this->reviews->cancelInactive($request->identity->workspaceId, $request->identity->id, $active, $at);
    }
}
