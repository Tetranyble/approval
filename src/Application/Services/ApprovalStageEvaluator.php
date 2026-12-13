<?php

namespace Tetranyble\Approval\Application\Services;

use DateTimeImmutable;
use DomainException;
use Tetranyble\Approval\Application\Configuration\CompiledStage;
use Tetranyble\Approval\Application\DTO\StageData;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\ApprovalAssignmentSnapshot;
use Tetranyble\Approval\Domain\Authorization\AuthorizationAssessment;
use Tetranyble\Approval\Domain\Authorization\AuthorizationContext;
use Tetranyble\Approval\Domain\Authorization\AuthorizationEvaluator;
use Tetranyble\Approval\Domain\Authorization\AuthorizationMode;
use Tetranyble\Approval\Domain\Authorization\AuthorizationOutcome;
use Tetranyble\Approval\Domain\Authorization\AutomatedEvaluation;
use Tetranyble\Approval\Domain\Authorization\AutomatedOutcome;
use Tetranyble\Approval\Domain\Authorization\ExceptionReviewDecision;
use Tetranyble\Approval\Domain\Decision\DecisionContext;
use Tetranyble\Approval\Domain\Decision\DecisionStatus;
use Tetranyble\Approval\Domain\Rejection\RejectionContext;
use Tetranyble\Approval\Domain\Rejection\RejectionDisposition;
use Tetranyble\Approval\Domain\Rejection\RejectionEngine;
use Tetranyble\Approval\Domain\Request\ApprovalRequest;
use Tetranyble\Approval\Domain\Request\StageEvaluation;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyContext;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyEvaluator;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyStatus;
use Tetranyble\Approval\Domain\SeparationOfDuties\ProposedVote;
use Tetranyble\Approval\Domain\SeparationOfDuties\RecordedVote;

/**
 * Composes existing domain categories. It never trusts a StageEvaluation supplied by a caller.
 */
class ApprovalStageEvaluator
{
    public function __construct(
        private RejectionEngine $rejections,
        private AuthorizationEvaluator $authorization,
    ) {}

    public function automatedEvaluation(CompiledStage $stage, StageData $facts): AutomatedEvaluation
    {
        return $this->authorization->evaluateAutomated($stage->authorization, $facts->automationFacts);
    }

    public function assessVote(
        ApprovalRequest $request,
        CompiledStage $stage,
        StageData $facts,
        string $principalId,
        string $actorId,
        DateTimeImmutable $at,
    ): void {
        $assessment = (new DutyEvaluator($stage->sod))->assessVote(
            $this->dutyContext($request, $stage, $facts, $at),
            new ProposedVote($principalId, $actorId),
        );

        if (! $assessment->permitted) {
            throw new DomainException('Separation of duties denied vote: '.implode(',', $assessment->reasonCodes));
        }
    }

    public function evaluate(
        ApprovalRequest $request,
        CompiledStage $stage,
        ?ApprovalAssignmentSnapshot $assignments,
        StageData $facts,
        DateTimeImmutable $at,
    ): StageEvaluation {
        $vetoReviews = $request->vetoReviewsForStage($stage->key);
        $manual = $stage->authorization->mode !== AuthorizationMode::RULE_BASED;
        $humanStatus = null;
        $rejection = RejectionDisposition::NO_BLOCK;

        if ($manual) {
            if ($assignments === null || $stage->decision === null) {
                throw new DomainException('Missing frozen assignment or human decision rule');
            }
            $weights = [];
            foreach ($assignments->slots as $slot) {
                $weights[$slot->principalId] = $slot->weight;
            }
            $context = new DecisionContext($weights, $request->votesForStage($stage->key));
            $humanStatus = $stage->decision->evaluate($context);
            $rejection = $this->rejections->evaluate(
                $stage->rejection,
                new RejectionContext($context, $humanStatus, $vetoReviews, $facts->rejectionFacts),
            )->disposition;
        }

        $authorization = $this->authorization->evaluate(
            $stage->authorization,
            new AuthorizationContext(
                $request->stageInstanceId($stage->key),
                $humanStatus,
                $manual,
                $facts->automationFacts,
            )
        );

        // An exception can override REVIEW only. FAIL and independent human/SoD
        // requirements are never overridden by a reviewer.
        $review = $request->exceptionReviewForStage($stage->key);
        if ($review !== null) {
            $automated = $this->automatedEvaluation($stage, $facts);
            if ($automated->outcome !== AutomatedOutcome::REVIEW ||
                $review->handlerKey !== $stage->reviewHandler ||
                $review->ruleKey !== $stage->authorization->ruleKey ||
                $review->ruleVersion !== $stage->authorization->ruleVersion ||
                $review->automationReason !== $automated->reasonCode ||
                ! hash_equals($review->factsHash, ExceptionReviewFingerprint::hash($facts->automationFacts))) {
                throw new DomainException('Exception review evidence no longer matches the rule or facts');
            }
            $newOutcome = $review->decision === ExceptionReviewDecision::DENY
                ? AuthorizationOutcome::DENIED
                : (($manual && $humanStatus !== DecisionStatus::SATISFIED)
                    ? AuthorizationOutcome::PENDING : AuthorizationOutcome::SATISFIED);
            $authorization = new AuthorizationAssessment(
                $newOutcome,
                $review->decision === ExceptionReviewDecision::DENY
                    ? 'EXCEPTION_REVIEW_DENIED' : 'EXCEPTION_REVIEW_ALLOWED',
                $stage->authorization->ruleKey,
                $stage->authorization->ruleVersion,
                AutomatedOutcome::REVIEW,
                $automated->reasonCode,
            );
        }
        // Without an authenticated, durable review result, REVIEW_REQUIRED remains
        // pending; StageEvaluation::terminalStageState() cannot approve it.

        $sod = $manual
            ? (new DutyEvaluator($stage->sod))->assessCompletion(
                $this->dutyContext($request, $stage, $facts, $at)
            )->status
            : DutyStatus::SATISFIED;

        return new StageEvaluation(
            $stage->authorization->mode,
            $humanStatus,
            $rejection,
            $authorization->outcome,
            $sod,
        );
    }

    public function dutyContext(
        ApprovalRequest $request,
        CompiledStage $stage,
        StageData $facts,
        DateTimeImmutable $at,
    ): DutyContext {
        $recorded = [];
        foreach (array_keys($request->stageStates()) as $stageKey) {
            foreach ($request->decisionsForStage($stageKey) as $decision) {
                $recorded[] = new RecordedVote(
                    $request->identity->id,
                    $decision->stageKey,
                    $decision->principalId,
                    $decision->actorId,
                    $decision->vote,
                    $decision->decidedAt,
                );
            }
        }

        return new DutyContext(
            workflowInstanceId: $request->identity->id,
            stageKey: $stage->key,
            scopeKey: $facts->scopeKey,
            requesterId: $request->identity->requesterId,
            makerId: $request->identity->makerId,
            asOf: $at,
            directory: $facts->directory,
            recordedVotes: $recorded,
        );
    }
}
