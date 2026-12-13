<?php

namespace Tetranyble\Approval\Application\Services;

use DateTimeImmutable;
use DomainException;
use Tetranyble\Approval\Application\Commands\CancelApproval;
use Tetranyble\Approval\Application\Commands\CastApprovalDecision;
use Tetranyble\Approval\Application\Commands\RecordApprovalExceptionReview;
use Tetranyble\Approval\Application\Commands\RecordApprovalVeto;
use Tetranyble\Approval\Application\Commands\RequestApprovalRevision;
use Tetranyble\Approval\Application\Commands\ResubmitApproval;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\Configuration\ApprovalRequestReconstitutor;
use Tetranyble\Approval\Application\Configuration\CompiledStage;
use Tetranyble\Approval\Application\Configuration\CompiledWorkflow;
use Tetranyble\Approval\Application\Configuration\WorkflowCompiler;
use Tetranyble\Approval\Application\DTO\ApprovalOperationResult;
use Tetranyble\Approval\Application\DTO\StageData;
use Tetranyble\Approval\Application\Identity\HostReference;
use Tetranyble\Approval\Application\Port\In\ApprovalActorEligibility;
use Tetranyble\Approval\Application\Port\In\ApprovalApplication;
use Tetranyble\Approval\Application\Port\In\ApprovalRevisionApplication;
use Tetranyble\Approval\Application\Port\Out\ApprovalAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Application\Port\Out\ApprovalExceptionReviewGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalIdGenerator;
use Tetranyble\Approval\Application\Port\Out\ApprovalRuntimeProvider;
use Tetranyble\Approval\Application\Port\Out\ApprovalVetoAccessGuard;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalAssignmentRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalCommandReceiptRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalExceptionReviewRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalRequestRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalTransactionManager;
use Tetranyble\Approval\Application\Port\Out\Persistence\DelegationAuthorityRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ManagedAssignmentRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\PublishedWorkflowRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\ApprovalAssignmentSnapshot;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\ApprovalSlot;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\CommandReceipt;
use Tetranyble\Approval\Domain\Assignment\AssignmentContext;
use Tetranyble\Approval\Domain\Assignment\AssignmentEngine;
use Tetranyble\Approval\Domain\Assignment\AssignmentStrategy;
use Tetranyble\Approval\Domain\Authorization\AuthorizationMode;
use Tetranyble\Approval\Domain\Authorization\AuthorizationOutcome;
use Tetranyble\Approval\Domain\Coordination\CoordinationContext;
use Tetranyble\Approval\Domain\Coordination\CoordinationMode;
use Tetranyble\Approval\Domain\Coordination\ParallelCoordinator;
use Tetranyble\Approval\Domain\Coordination\SequentialCoordinator;
use Tetranyble\Approval\Domain\Decision\DecisionContext;
use Tetranyble\Approval\Domain\Decision\DecisionStatus;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\Delegation\DelegationContext;
use Tetranyble\Approval\Domain\Delegation\DelegationEvaluator;
use Tetranyble\Approval\Domain\Rejection\RejectionPolicyType;
use Tetranyble\Approval\Domain\Request\ApprovalDecision;
use Tetranyble\Approval\Domain\Request\ApprovalDomainEvent;
use Tetranyble\Approval\Domain\Request\ApprovalExceptionReview;
use Tetranyble\Approval\Domain\Request\ApprovalRequest;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;
use Tetranyble\Approval\Domain\Request\ApprovalVetoReview;
use Tetranyble\Approval\Domain\Request\RevisionDisposition;
use Tetranyble\Approval\Domain\Request\RevisionPolicy;
use Tetranyble\Approval\Domain\Routing\StageState;
use Tetranyble\Approval\Domain\SeparationOfDuties\Constraints\DistinctApprovers;

/**
 * Application boundary for submission, human decisions, cancellation and due expiration.
 * Every write happens inside ApprovalTransactionManager::transaction().
 * This service never accepts a precomputed StageEvaluation from an API caller.
 */
class ApprovalApplicationService implements ApprovalActorEligibility, ApprovalApplication, ApprovalRevisionApplication
{
    public function __construct(
        private ApprovalTransactionManager $transactions,
        private ApprovalRequestRepository $requests,
        private PublishedWorkflowRepository $workflows,
        private ApprovalAssignmentRepository $assignments,
        private DelegationAuthorityRepository $delegations,
        private ApprovalCommandReceiptRepository $receipts,
        private WorkflowCompiler $compiler,
        private ApprovalRequestReconstitutor $reconstitutor,
        private AssignmentEngine $assignmentEngine,
        private ApprovalStageEvaluator $evaluator,
        private ApprovalEventPersister $events,
        private ApprovalRuntimeProvider $runtime,
        private ApprovalAccessGuard $access,
        private ApprovalClock $clock,
        private ApprovalIdGenerator $ids,
        private ApprovalTimeoutRegistrar $timeouts,
        private ?ApprovalExceptionReviewRepository $exceptionReviews = null,
        private ?ApprovalExceptionReviewRegistrar $exceptionRegistrar = null,
        private ?ApprovalExceptionReviewGuard $exceptionGuard = null,
        private ?ApprovalVetoAccessGuard $vetoGuard = null,
        private ?ManagedAssignmentRepository $managedAssignments = null,
    ) {}

    public function submit(SubmitApproval $command): ApprovalOperationResult
    {
        $fingerprint = $this->fingerprint('SUBMIT', [
            $command->workspaceId, $command->workflowKey, $command->subjectType,
            $command->subjectId, $command->actorId,
        ]);

        return $this->transactions->transaction(function () use ($command, $fingerprint): ApprovalOperationResult {
            $this->access->assertCanSubmit($command);
            if ($replay = $this->replay($command->workspaceId, $command->commandKey, $fingerprint, submission: $command)) {
                return $replay;
            }
            $now = $this->clock->now();
            $trusted = $this->runtime->submission($command, $now);
            $version = $this->workflows->currentPublished($command->workspaceId, $command->workflowKey)
                ?? throw new DomainException('No published workflow available');
            $compiled = $this->compiler->compile($version->definition);
            $identity = new ApprovalRequestIdentity(
                id: $this->ids->nextRequestId(),
                workspaceId: $command->workspaceId,
                workflowKey: $command->workflowKey,
                workflowVersionId: $version->definition->versionId,
                subjectType: $command->subjectType,
                subjectId: $command->subjectId,
                requesterId: $command->actorId,
                makerId: $trusted->makerId,
                signatureFingerprint: $trusted->signatureFingerprint,
            );
            $request = $compiled->submit($identity, $trusted->routingFacts, $now);
            $newAssignments = [];
            $this->advanceActiveStages($request, $compiled, $now, $newAssignments, true);
            $this->prepareInitialSignatures($request, $compiled, $newAssignments, $now);

            $this->persistNewRequest($request, $compiled, $newAssignments, $now);
            $this->saveReceipt($command->workspaceId, $command->commandKey, $fingerprint, $identity->id);

            return new ApprovalOperationResult($identity->id, $request->status());
        });
    }

    public function requestRevision(RequestApprovalRevision $command): ApprovalOperationResult
    {
        $fingerprint = $this->fingerprint('REQUEST_REVISION', [
            $command->workspaceId, $command->requestId, $command->stageKey,
            $command->actorId, $command->disposition->value, $command->comment,
        ]);

        return $this->transactions->transaction(function () use ($command, $fingerprint): ApprovalOperationResult {
            [$request, $workflow, $version] = $this->loadForUpdate($command->workspaceId, $command->requestId);
            $this->access->assertCanVote($request->identity, $command->stageKey, $command->actorId);
            if ($replay = $this->replay($command->workspaceId, $command->commandKey, $fingerprint, $request)) {
                return $replay;
            }
            $stage = $workflow->stage($command->stageKey);
            if ($stage->revisionPolicy === RevisionPolicy::DISABLED ||
                ($command->disposition === RevisionDisposition::DEFERRED && ! $stage->allowDefer)) {
                throw new DomainException('Revision disposition is not enabled by the workflow');
            }
            $now = $this->clock->now();
            if ($this->expireIfDue($request, $now)) {
                $this->requests->update($request->snapshot(), $version);
                $this->timeouts->synchronize($request, $workflow, $now);
                $this->synchronizeExceptionReviews($request, $workflow, $now);
                $this->events->persist($request);
                $this->saveReceipt($command->workspaceId, $command->commandKey, $fingerprint, $command->requestId);

                return new ApprovalOperationResult($command->requestId, $request->status(), reasonCode: 'STAGE_EXPIRED');
            }
            $frozen = $this->assignments->findForStage($command->workspaceId, $command->requestId, $command->stageKey)
                ?? throw new DomainException('Frozen stage assignment is missing');
            $facts = $this->runtime->stage($request->identity, $command->stageKey, $now);
            $this->assertRuntimeMatchesSnapshot($request, $frozen, $facts, $command->stageKey);
            $this->assertDirectSlot($request, $stage, $frozen, $facts, $command->actorId, $now);
            $request->requestRevision($stage->key, $command->actorId, $command->disposition, $command->comment, $now);
            $this->requests->update($request->snapshot(), $version);
            $this->timeouts->synchronize($request, $workflow, $now);
            $this->synchronizeExceptionReviews($request, $workflow, $now);
            $this->events->persist($request);
            $this->saveReceipt($command->workspaceId, $command->commandKey, $fingerprint, $command->requestId);

            return new ApprovalOperationResult($command->requestId, $request->status());
        });
    }

    public function resubmit(ResubmitApproval $command): ApprovalOperationResult
    {
        $fingerprint = $this->fingerprint('RESUBMIT', [
            $command->workspaceId, $command->requestId, $command->actorId,
        ]);

        return $this->transactions->transaction(function () use ($command, $fingerprint): ApprovalOperationResult {
            [$previous, $workflow] = $this->loadForUpdate($command->workspaceId, $command->requestId);
            $prior = $previous->identity;
            if ($command->actorId !== $prior->requesterId) {
                throw new DomainException('Only the original requester can resubmit');
            }
            $submission = new SubmitApproval(
                $prior->workspaceId, $prior->workflowKey, $prior->subjectType,
                $prior->subjectId, $command->actorId, $command->commandKey,
            );
            $this->access->assertCanSubmit($submission);
            if ($replay = $this->replay($command->workspaceId, $command->commandKey, $fingerprint,
                submission: $submission, predecessorId: $prior->id)) {
                return $replay;
            }
            if (! in_array($previous->status(), [ApprovalRequestStatus::RETURNED, ApprovalRequestStatus::DEFERRED], true)) {
                throw new DomainException('Only returned or deferred requests can be resubmitted');
            }
            $stage = $workflow->stage(array_key_first($workflow->stages()));
            if ($stage->revisionPolicy === RevisionPolicy::DISABLED) {
                throw new DomainException('Workflow does not support resubmission');
            }
            $now = $this->clock->now();
            $trusted = $this->runtime->submission($submission, $now);
            $identity = new ApprovalRequestIdentity(
                id: $this->ids->nextRequestId(),
                workspaceId: $prior->workspaceId,
                workflowKey: $prior->workflowKey,
                workflowVersionId: $prior->workflowVersionId,
                subjectType: $prior->subjectType,
                subjectId: $prior->subjectId,
                requesterId: $prior->requesterId,
                makerId: $trusted->makerId,
                predecessorId: $prior->id,
                signatureFingerprint: $trusted->signatureFingerprint,
            );
            // A new attempt pins the same published version. The unique predecessor
            // constraint prevents two successful successors, including concurrent retries.
            $request = $workflow->submit($identity, $trusted->routingFacts, $now);
            $newAssignments = [];
            $this->advanceActiveStages($request, $workflow, $now, $newAssignments, true);
            $this->prepareInitialSignatures($request, $workflow, $newAssignments, $now, $previous);
            $this->persistNewRequest($request, $workflow, $newAssignments, $now);
            $this->saveReceipt($command->workspaceId, $command->commandKey, $fingerprint, $identity->id);

            return new ApprovalOperationResult($identity->id, $request->status());
        });
    }

    public function castDecision(CastApprovalDecision $command): ApprovalOperationResult
    {
        $fingerprint = $this->fingerprint('CAST_DECISION', [
            $command->workspaceId, $command->requestId, $command->stageKey,
            $command->principalId, $command->actorId, $command->vote->value,
            $command->reasonCode,
        ]);

        return $this->transactions->transaction(function () use ($command, $fingerprint): ApprovalOperationResult {
            [$request, $workflow, $storageVersion] = $this->loadForUpdate($command->workspaceId, $command->requestId);
            $this->access->assertCanVote($request->identity, $command->stageKey, $command->actorId);
            if ($replay = $this->replay($command->workspaceId, $command->commandKey, $fingerprint, $request)) {
                return $replay;
            }
            $now = $this->clock->now();

            // Commit expiry, rather than throwing inside a transaction and rolling it back.
            if ($this->expireIfDue($request, $now)) {
                $this->requests->update($request->snapshot(), $storageVersion);
                $this->timeouts->synchronize($request, $workflow, $now);
                $this->synchronizeExceptionReviews($request, $workflow, $now);
                $this->events->persist($request);
                $this->saveReceipt($command->workspaceId, $command->commandKey, $fingerprint, $command->requestId);

                return new ApprovalOperationResult($command->requestId, $request->status(), reasonCode: 'STAGE_EXPIRED');
            }

            [$stage, $frozen, $facts, $delegation] = $this->assertVoteEligible($request, $workflow, $command, $now);
            $request->recordDecision(new ApprovalDecision(
                id: $this->ids->nextDecisionId(),
                stageKey: $command->stageKey,
                principalId: $command->principalId,
                actorId: $command->actorId,
                vote: $command->vote,
                decidedAt: $now,
                delegationEvidenceId: $delegation->authorityEvidenceId,
                delegationMode: $delegation->authoritySource,
                reasonCode: $command->reasonCode,
            ));

            // Evaluate from the aggregate's recorded votes, never the HTTP body.
            $this->evaluateActiveStage($request, $workflow, $command->stageKey, $frozen, $facts, $now);
            $newAssignments = [];
            if ($request->status() === ApprovalRequestStatus::IN_PROGRESS) {
                $this->advanceActiveStages($request, $workflow, $now, $newAssignments);
            }
            $this->requests->update($request->snapshot(), $storageVersion);
            foreach ($newAssignments as $new) {
                $this->assignments->insertIfAbsent($new);
            }
            $this->timeouts->synchronize($request, $workflow, $now);
            $this->synchronizeExceptionReviews($request, $workflow, $now);
            $this->events->persist($request);
            $this->saveReceipt($command->workspaceId, $command->commandKey, $fingerprint, $command->requestId);

            return new ApprovalOperationResult($command->requestId, $request->status(), decisionRecorded: true);
        });
    }

    public function canApprove(string $workspaceId, string $requestId, string $stageKey, string $actorId): bool
    {
        try {
            return $this->transactions->transaction(function () use ($workspaceId, $requestId, $stageKey, $actorId): bool {
                [$request, $workflow] = $this->loadForUpdate($workspaceId, $requestId);
                $this->access->assertCanVote($request->identity, $stageKey, $actorId);
                $now = $this->clock->now();
                // This check is read-only; an elapsed deadline denies eligibility without persisting changes.
                if ($this->expireIfDue($request, $now)) {
                    return false;
                }
                $this->assertVoteEligible($request, $workflow, new CastApprovalDecision(
                    $workspaceId, $requestId, $stageKey, $actorId, $actorId, Vote::APPROVE, 'eligibility-check',
                ), $now);

                return true;
            });
        } catch (DomainException|\InvalidArgumentException) {
            return false;
        }
    }

    private function assertVoteEligible(ApprovalRequest $request, CompiledWorkflow $workflow, CastApprovalDecision $command, DateTimeImmutable $now): array
    {
        if ($request->status() !== ApprovalRequestStatus::IN_PROGRESS ||
            $request->stageState($command->stageKey) !== StageState::ACTIVE) {
            throw new DomainException('Requested stage is not active');
        }
        $stage = $workflow->stage($command->stageKey);
        if ($stage->authorization->mode === AuthorizationMode::RULE_BASED) {
            throw new DomainException('Automated-only stage does not accept human decisions');
        }
        if ($command->vote === Vote::ABSTAIN && ! $stage->allowAbstain) {
            throw new DomainException('Abstention is not permitted by this stage');
        }
        if ($command->vote === Vote::REJECT && $stage->requireRejectionReason &&
            ($command->reasonCode === null || trim($command->reasonCode) === '')) {
            throw new DomainException('A rejection reason code is required');
        }
        foreach ($stage->rejection as $policy) {
            if ($policy->type === RejectionPolicyType::VETO &&
                (in_array($command->actorId, $policy->vetoReviewerIds, true) ||
                 in_array($command->principalId, $policy->vetoReviewerIds, true))) {
                throw new DomainException('Designated veto reviewer cannot exercise a voting slot');
            }
        }

        $frozen = $this->assignments->findForStage(
            $command->workspaceId, $command->requestId, $command->stageKey
        ) ?? throw new DomainException('Frozen stage assignment is missing');
        $facts = $this->runtime->stage($request->identity, $command->stageKey, $now);
        $this->assertRuntimeMatchesSnapshot($request, $frozen, $facts, $command->stageKey);
        $principals = array_map(static fn (ApprovalSlot $s): string => $s->principalId, $frozen->slots);
        $coordination = new CoordinationContext(true, $principals, $request->votesForStage($command->stageKey));
        $plan = match ($stage->coordination) {
            CoordinationMode::SEQUENTIAL => (new SequentialCoordinator)->plan($coordination),
            CoordinationMode::PARALLEL => (new ParallelCoordinator)->plan($coordination),
            default => throw new DomainException('Missing stage coordination mode'),
        };
        if (! $plan->canAct($command->principalId)) {
            throw new DomainException('Approval slot is not currently actionable');
        }

        $evidence = $this->delegations->findForAction(
            $request->identity->workspaceId,
            $frozen->scopeKey,
            $request->identity->workflowKey,
            $command->stageKey,
            $command->principalId,
            $command->actorId,
            $now,
        );
        $delegation = (new DelegationEvaluator)->assess(
            $stage->delegation,
            new DelegationContext(
                $request->identity->workspaceId, $frozen->scopeKey,
                $request->identity->workflowKey, $command->stageKey,
                $request->stageInstanceId($command->stageKey), $now,
                $principals, $plan->actionableApproverIds,
                $request->recordedActorsForStage($command->stageKey),
            ),
            $facts->directory,
            $evidence,
            $command->principalId,
            $command->actorId,
        );
        if (! $delegation->permitted) {
            throw new DomainException('Delegation denied: '.$delegation->reasonCode);
        }

        $priorExceptionReview = $request->exceptionReviewForStage($command->stageKey);
        if ($priorExceptionReview !== null &&
            ($command->actorId === $priorExceptionReview->reviewerId ||
             $command->principalId === $priorExceptionReview->reviewerId)) {
            throw new DomainException('Exception reviewer cannot also exercise a committee voting slot');
        }
        $this->assertExceptionFactsUnchanged($request, $stage, $facts, $now);
        $this->evaluator->assessVote(
            $request, $stage, $facts, $command->principalId, $command->actorId, $now
        );

        return [$stage, $frozen, $facts, $delegation];
    }

    public function recordExceptionReview(RecordApprovalExceptionReview $command): ApprovalOperationResult
    {
        $fingerprint = $this->fingerprint('EXCEPTION_REVIEW', [
            $command->workspaceId, $command->requestId, $command->stageKey,
            $command->actorId, $command->decision->value, $command->reasonCode,
        ]);

        return $this->transactions->transaction(function () use ($command, $fingerprint): ApprovalOperationResult {
            if ($this->exceptionReviews === null || $this->exceptionRegistrar === null || $this->exceptionGuard === null) {
                throw new DomainException('Exception review requires a registered repository, registrar and host access guard');
            }
            [$request, $workflow, $version] = $this->loadForUpdate($command->workspaceId, $command->requestId);
            $stage = $workflow->stage($command->stageKey);
            if ($stage->authorization->mode === AuthorizationMode::MANUAL) {
                throw new DomainException('Only automated or hybrid stages may receive an exception review');
            }
            $this->exceptionGuard->assertCanReview(
                $request->identity, $command->stageKey, $stage->reviewHandler
                    ?? throw new DomainException('No review handler configured'),
                $stage->authorization->ruleKey, $stage->authorization->ruleVersion,
                $command->actorId,
            );
            if ($replay = $this->replay($command->workspaceId, $command->commandKey, $fingerprint, $request)) {
                return $replay;
            }
            $now = $this->clock->now();
            if ($this->expireIfDue($request, $now)) {
                $this->requests->update($request->snapshot(), $version);
                $this->timeouts->synchronize($request, $workflow, $now);
                $this->synchronizeExceptionReviews($request, $workflow, $now);
                $this->events->persist($request);
                $this->saveReceipt($command->workspaceId, $command->commandKey, $fingerprint, $command->requestId);

                return new ApprovalOperationResult($command->requestId, $request->status(), reasonCode: 'STAGE_EXPIRED');
            }
            if ($request->stageState($command->stageKey) !== StageState::ACTIVE) {
                throw new DomainException('Exception review stage is not active');
            }
            if ($command->actorId === $request->identity->requesterId ||
                $command->actorId === $request->identity->makerId) {
                throw new DomainException('Requester or maker cannot authorize their own exception');
            }
            foreach ($request->decisionsForStage($command->stageKey) as $vote) {
                if ($vote->actorId === $command->actorId || $vote->principalId === $command->actorId) {
                    throw new DomainException('Exception reviewer cannot be a stage approver');
                }
            }
            // Check even the UNCAST frozen slots, not just existing decisions.
            $assignment = $stage->authorization->mode !== AuthorizationMode::RULE_BASED
                ? ($this->assignments->findForStage($command->workspaceId, $command->requestId, $command->stageKey)
                    ?? throw new DomainException('Hybrid stage assignment missing'))
                : null;
            if ($assignment !== null) {
                foreach ($assignment->slots as $slot) {
                    if ($slot->principalId === $command->actorId) {
                        throw new DomainException('Exception reviewer cannot own an approval slot in the same stage');
                    }
                }
            }
            $task = $this->exceptionReviews->findForStage($command->workspaceId, $command->requestId, $command->stageKey)
                ?? throw new DomainException('Exception review task has not been registered');
            if ($task->status !== 'PENDING') {
                throw new DomainException('Exception review task was already resolved');
            }
            $facts = $this->runtime->stage($request->identity, $command->stageKey, $now);
            $this->assertFactsWorkspace($request, $facts);
            $reviewer = $facts->directory->find($command->actorId);
            if ($reviewer === null || ! $reviewer->active) {
                throw new DomainException('Exception reviewer is not an active workspace member');
            }
            $expected = $this->exceptionRegistrar->expectedTask($request, $stage, $facts, $now)
                ?? throw new DomainException('Automated rule no longer requires review; authorization must be recalculated');
            $task->assertsSameRequirement($expected);
            $review = new ApprovalExceptionReview(
                id: $this->ids->nextDecisionId(),
                stageKey: $command->stageKey,
                handlerKey: $task->handlerKey,
                ruleKey: $task->ruleKey,
                ruleVersion: $task->ruleVersion,
                automationReason: $task->automationReason,
                factsHash: $task->factsHash,
                reviewerId: $command->actorId,
                decision: $command->decision,
                reviewedAt: $now,
                reasonCode: $command->reasonCode,
            );
            $request->recordExceptionReview($review);
            $this->exceptionReviews->complete($command->workspaceId, $command->requestId, $review);
            if ($assignment !== null) {
                $this->assertRuntimeMatchesSnapshot($request, $assignment, $facts, $command->stageKey);
            }
            $assessment = $this->evaluator->evaluate($request, $stage, $assignment, $facts, $now);
            $request->evaluateStage($command->stageKey, $assessment, $now);
            $newAssignments = [];
            if ($request->status() === ApprovalRequestStatus::IN_PROGRESS) {
                $this->advanceActiveStages($request, $workflow, $now, $newAssignments);
            }
            $this->requests->update($request->snapshot(), $version);
            foreach ($newAssignments as $new) {
                $this->assignments->insertIfAbsent($new);
            }
            $this->timeouts->synchronize($request, $workflow, $now);
            $this->synchronizeExceptionReviews($request, $workflow, $now);
            $this->events->persist($request);
            $this->saveReceipt($command->workspaceId, $command->commandKey, $fingerprint, $command->requestId);

            return new ApprovalOperationResult($command->requestId, $request->status(), reasonCode: 'EXCEPTION_REVIEW_'.$command->decision->value);
        });
    }

    public function recordVetoReview(RecordApprovalVeto $command): ApprovalOperationResult
    {
        $fingerprint = $this->fingerprint('VETO_REVIEW', [
            $command->workspaceId, $command->requestId, $command->stageKey,
            $command->actorId, $command->decision->value, $command->reasonCode,
        ]);

        return $this->transactions->transaction(function () use ($command, $fingerprint): ApprovalOperationResult {
            if ($this->vetoGuard === null) {
                throw new DomainException('Veto operation requires a host authorization guard');
            }
            [$request, $workflow, $storageVersion] = $this->loadForUpdate($command->workspaceId, $command->requestId);
            $this->vetoGuard->assertCanReview($request->identity, $command->stageKey, $command->actorId);
            $stage = $workflow->stage($command->stageKey);
            $designated = [];
            foreach ($stage->rejection as $policy) {
                if ($policy->type === RejectionPolicyType::VETO) {
                    $designated = [...$designated, ...$policy->vetoReviewerIds];
                }
            }
            if ($designated === [] || ! in_array($command->actorId, $designated, true)) {
                throw new DomainException('Actor is not a designated veto reviewer');
            }
            if ($stage->authorization->mode === AuthorizationMode::RULE_BASED) {
                throw new DomainException('Automated-only stages do not accept veto reviews');
            }
            if (in_array($command->actorId, [$request->identity->requesterId, $request->identity->makerId], true)) {
                throw new DomainException('Maker/requester cannot exercise veto authority');
            }

            if ($replay = $this->replay($command->workspaceId, $command->commandKey, $fingerprint, $request)) {
                return $replay;
            }

            $now = $this->clock->now();
            if ($this->expireIfDue($request, $now)) {
                $this->requests->update($request->snapshot(), $storageVersion);
                $this->timeouts->synchronize($request, $workflow, $now);
                $this->synchronizeExceptionReviews($request, $workflow, $now);
                $this->events->persist($request);
                $this->saveReceipt($command->workspaceId, $command->commandKey, $fingerprint, $command->requestId);

                return new ApprovalOperationResult($command->requestId, $request->status(), reasonCode: 'STAGE_EXPIRED');
            }
            if ($request->stageState($command->stageKey) !== StageState::ACTIVE) {
                throw new DomainException('Veto stage is not active');
            }
            $frozen = $this->assignments->findForStage(
                $command->workspaceId, $command->requestId, $command->stageKey
            ) ?? throw new DomainException('Veto stage has no frozen assignment');
            $facts = $this->runtime->stage($request->identity, $command->stageKey, $now);
            $this->assertRuntimeMatchesSnapshot($request, $frozen, $facts, $command->stageKey);
            $reviewer = $facts->directory->find($command->actorId);
            if ($reviewer === null || ! $reviewer->active) {
                throw new DomainException('Veto reviewer is not an active workspace member');
            }
            foreach ($frozen->slots as $slot) {
                if ($slot->principalId === $command->actorId) {
                    throw new DomainException('Veto reviewer cannot own a voting slot in the same stage');
                }
            }
            foreach ($request->decisionsForStage($command->stageKey) as $vote) {
                if ($vote->principalId === $command->actorId || $vote->actorId === $command->actorId) {
                    throw new DomainException('Veto reviewer cannot also have voted in the stage');
                }
            }
            $this->assertExceptionFactsUnchanged($request, $stage, $facts, $now);
            $request->recordVetoReview(new ApprovalVetoReview(
                id: $this->ids->nextDecisionId(),
                stageKey: $command->stageKey,
                reviewerId: $command->actorId,
                decision: $command->decision,
                reviewedAt: $now,
                reasonCode: $command->reasonCode,
            ));
            $this->evaluateActiveStage($request, $workflow, $command->stageKey, $frozen, $facts, $now);
            $newAssignments = [];
            if ($request->status() === ApprovalRequestStatus::IN_PROGRESS) {
                $this->advanceActiveStages($request, $workflow, $now, $newAssignments);
            }
            $this->requests->update($request->snapshot(), $storageVersion);
            foreach ($newAssignments as $new) {
                $this->assignments->insertIfAbsent($new);
            }
            $this->timeouts->synchronize($request, $workflow, $now);
            $this->synchronizeExceptionReviews($request, $workflow, $now);
            $this->events->persist($request);
            $this->saveReceipt($command->workspaceId, $command->commandKey, $fingerprint, $command->requestId);

            return new ApprovalOperationResult(
                $command->requestId, $request->status(), reasonCode: 'VETO_REVIEW_'.$command->decision->value
            );
        });
    }

    public function cancel(CancelApproval $command): ApprovalOperationResult
    {
        $fingerprint = $this->fingerprint('CANCEL', [
            $command->workspaceId, $command->requestId, $command->actorId, $command->reasonCode,
        ]);

        return $this->transactions->transaction(function () use ($command, $fingerprint): ApprovalOperationResult {
            [$request, $workflow, $version] = $this->loadForUpdate($command->workspaceId, $command->requestId);
            $this->access->assertCanCancel($request->identity, $command->actorId);
            if ($replay = $this->replay($command->workspaceId, $command->commandKey, $fingerprint, $request)) {
                return $replay;
            }
            $now = $this->clock->now();
            $expired = $this->expireIfDue($request, $now);
            if (! $expired) {
                foreach ($workflow->stages() as $stage) {
                    if (! $stage->allowCancel) {
                        throw new DomainException('Cancellation is disabled for this workflow');
                    }
                }
                $request->cancel($command->reasonCode, $now);
            }
            $this->requests->update($request->snapshot(), $version);
            $this->timeouts->synchronize($request, $workflow, $now);
            $this->synchronizeExceptionReviews($request, $workflow, $now);
            $this->events->persist($request);
            $this->saveReceipt($command->workspaceId, $command->commandKey, $fingerprint, $command->requestId);

            return new ApprovalOperationResult(
                $command->requestId, $request->status(), reasonCode: $expired ? 'STAGE_EXPIRED' : null
            );
        });
    }

    /**
     * Call from a trusted scheduler/worker. Handles due EXPIRE actions only.
     * REMIND/ESCALATE require the durable timeout-action ledger still to be built.
     */
    public function expireDue(string $workspaceId, string $requestId): ApprovalOperationResult
    {
        return $this->transactions->transaction(function () use ($workspaceId, $requestId): ApprovalOperationResult {
            [$request, $workflow, $version] = $this->loadForUpdate($workspaceId, $requestId);
            $now = $this->clock->now();
            if ($this->expireIfDue($request, $now)) {
                $this->requests->update($request->snapshot(), $version);
                $this->timeouts->synchronize($request, $workflow, $now);
                $this->synchronizeExceptionReviews($request, $workflow, $now);
                $this->events->persist($request);
            }

            return new ApprovalOperationResult($requestId, $request->status());
        });
    }

    /** @return array{ApprovalRequest, CompiledWorkflow, int} */
    private function loadForUpdate(string $workspaceId, string $requestId): array
    {
        $stored = $this->requests->findForUpdate($workspaceId, $requestId)
            ?? throw new DomainException('Approval request not found');
        $identity = $stored->snapshot->identity;
        if ($identity->workspaceId !== $workspaceId || $identity->id !== $requestId) {
            throw new DomainException('Approval request not found');
        }
        $published = $this->workflows->findPublished(
            $workspaceId, $identity->workflowKey, $identity->workflowVersionId
        ) ?? throw new DomainException('Pinned published workflow version is missing');
        $workflow = $this->compiler->compile($published->definition);
        $aggregate = $this->reconstitutor->restore($workflow, $stored->snapshot);

        return [$aggregate, $workflow, $stored->storageVersion];
    }

    private function expireIfDue(ApprovalRequest $request, DateTimeImmutable $now): bool
    {
        if ($request->status() !== ApprovalRequestStatus::IN_PROGRESS) {
            return false;
        }
        $due = [];
        foreach ($request->stageStates() as $key => $state) {
            $deadline = $request->stageExpiryAt($key);
            if ($state === StageState::ACTIVE && $deadline !== null && $now >= $deadline) {
                $due[$key] = $deadline;
            }
        }
        if ($due === []) {
            return false;
        }
        // Stable ordering for multiple simultaneous stage deadlines.
        uksort($due, static fn (string $a, string $b): int => ($due[$a] <=> $due[$b]) ?: strcmp($a, $b)
        );
        $request->expireStage(array_key_first($due), $now);

        return true;
    }

    /**
     * Freeze newly active manual stage assignments; automatically advance RULE_BASED stages.
     *
     * @param  array<string, ApprovalAssignmentSnapshot>  $newAssignments
     */
    private function advanceActiveStages(
        ApprovalRequest $request,
        CompiledWorkflow $workflow,
        DateTimeImmutable $now,
        array &$newAssignments,
        bool $beforeInitialInsert = false,
    ): void {
        $maximum = count($workflow->stages()) + 1;
        for ($pass = 0; $pass < $maximum; $pass++) {
            if ($request->status() !== ApprovalRequestStatus::IN_PROGRESS) {
                return;
            }
            $advanced = false;
            foreach ($request->stageStates() as $key => $state) {
                if ($state !== StageState::ACTIVE) {
                    continue;
                }
                $stage = $workflow->stage($key);
                $facts = $this->runtime->stage($request->identity, $key, $now);
                $this->assertFactsWorkspace($request, $facts);

                if ($stage->authorization->mode !== AuthorizationMode::RULE_BASED) {
                    if (! isset($newAssignments[$key])) {
                        $existing = $this->assignments->findForStage(
                            $request->identity->workspaceId, $request->identity->id, $key
                        );
                        if ($existing === null) {
                            if (! $this->wasActivatedInCurrentCommand($request, $key)) {
                                throw new DomainException('Active stage lacks previously frozen assignment');
                            }
                            $newAssignments[$key] = $this->freezeAssignment($request, $stage, $facts, $now);
                        } else {
                            $this->assertRuntimeMatchesSnapshot($request, $existing, $facts, $key);
                        }
                    }

                    continue;
                }

                if (! $beforeInitialInsert) {
                    $this->assertExceptionFactsUnchanged($request, $stage, $facts, $now);
                }
                $evaluation = $this->evaluator->evaluate($request, $stage, null, $facts, $now);
                if ($evaluation->authorization === AuthorizationOutcome::REVIEW_REQUIRED &&
                    $this->exceptionRegistrar === null) {
                    throw new DomainException('Automated REVIEW requires durable exception-review registration');
                }
                if ($request->evaluateStage($key, $evaluation, $now)) {
                    $advanced = true;
                    break;
                }
            }
            if (! $advanced) {
                return;
            }
        }
        throw new DomainException('Automatic-stage advancement exceeded workflow stage bound');
    }

    private function freezeAssignment(
        ApprovalRequest $request,
        CompiledStage $stage,
        StageData $facts,
        DateTimeImmutable $now,
    ): ApprovalAssignmentSnapshot {
        $this->assertFactsWorkspace($request, $facts);
        if ($stage->assignment === null || $stage->decision === null) {
            throw new DomainException('Human stage has no compiled assignment or decision rule');
        }
        $positionActors = [];
        if ($stage->assignment->strategy === AssignmentStrategy::CONFIGURED) {
            $repository = $this->managedAssignments ?? throw new DomainException('Managed assignment repository is required');
            $managed = $repository->current($request->identity->workspaceId, $request->identity->workflowKey, $stage->key)['actors'];
            foreach ($stage->assignment->positions as $position) {
                $value = $position->source === 'REQUEST'
                    ? ($facts->selectedActors[$position->key] ?? null)
                    : ($managed[$position->key] ?? null);
                if ($value === null) {
                    throw new DomainException('Missing signatory position: '.$position->key);
                }
                $positionActors[$position->key] = HostReference::normalize($value);
            }
            ksort($positionActors, SORT_STRING);
        }
        $resolved = $this->assignmentEngine->resolve(
            $stage->assignment,
            new AssignmentContext(
                $request->identity->workspaceId,
                $facts->scopeKey,
                $request->identity->requesterId,
                $now,
                $facts->subjectOwnerId,
                $positionActors,
            ),
            $facts->directory,
        );
        $slots = [];
        foreach ($resolved->userIds as $principal) {
            // For SoD: a structurally prohibited principal cannot be assigned
            // even if someone else would later attempt to act as their delegate.
            try {
                $this->evaluator->assessVote($request, $stage, $facts, $principal, $principal, $now);
            } catch (DomainException $e) {
                if ($positionActors !== []) {
                    throw $e;
                }

                continue;
            }
            $slots[] = new ApprovalSlot(
                $principal,
                $stage->voterWeights[$principal] ?? 1,
                count($slots),
            );
        }
        if ($slots === []) {
            throw new DomainException('No independent eligible approver remains after SoD filtering');
        }
        foreach ($stage->rejection as $policy) {
            if ($policy->type !== RejectionPolicyType::VETO) {
                continue;
            }
            foreach ($slots as $slot) {
                if (in_array($slot->principalId, $policy->vetoReviewerIds, true)) {
                    throw new DomainException('Mandatory veto reviewer cannot also hold a human voting slot');
                }
            }
        }
        foreach ($stage->sod as $constraint) {
            if ($constraint instanceof DistinctApprovers && $constraint->minimum > count($slots)) {
                throw new DomainException('Distinct approver requirement exceeds frozen eligible slots');
            }
        }
        $weights = [];
        foreach ($slots as $slot) {
            $weights[$slot->principalId] = $slot->weight;
        }
        if ($stage->decision->evaluate(new DecisionContext($weights, [])) === DecisionStatus::IMPOSSIBLE) {
            throw new DomainException('Positive decision requirement is impossible with frozen assignment');
        }

        return new ApprovalAssignmentSnapshot(
            requestId: $request->identity->id,
            stageKey: $stage->key,
            workspaceId: $request->identity->workspaceId,
            workflowVersionId: $request->identity->workflowVersionId,
            scopeKey: $facts->scopeKey,
            strategy: $stage->assignment->strategy,
            resolvedAt: $now,
            businessOrdered: $resolved->hasBusinessOrder,
            provenanceHash: hash('sha256', json_encode([
                $request->identity->workflowVersionId,
                $stage->key,
                $stage->assignment->strategy->value,
                $facts->scopeKey,
                array_map(static fn (ApprovalSlot $s): array => [$s->principalId, $s->weight, $s->ordinal], $slots),
                $positionActors,
            ], JSON_THROW_ON_ERROR)),
            slots: $slots,
            positionActors: $positionActors,
        );
    }

    private function persistNewRequest(
        ApprovalRequest $request,
        CompiledWorkflow $workflow,
        array $assignments,
        DateTimeImmutable $now,
    ): void {
        $this->requests->insert($request->snapshot());
        foreach ($assignments as $frozen) {
            $this->assignments->insertIfAbsent($frozen);
        }
        $this->timeouts->synchronize($request, $workflow, $now);
        $this->synchronizeExceptionReviews($request, $workflow, $now);
        $this->events->persist($request);
    }

    private function prepareInitialSignatures(
        ApprovalRequest $request,
        CompiledWorkflow $workflow,
        array $assignments,
        DateTimeImmutable $now,
        ?ApprovalRequest $previous = null,
    ): void {
        foreach ($assignments as $key => $frozen) {
            $stage = $workflow->stage($key);
            if (! $stage->requesterAutoSign && $stage->revisionPolicy !== RevisionPolicy::PRESERVE_UNCHANGED) {
                continue;
            }
            $facts = $this->runtime->stage($request->identity, $key, $now);
            $this->assertRuntimeMatchesSnapshot($request, $frozen, $facts, $key);
            if ($stage->revisionPolicy === RevisionPolicy::PRESERVE_UNCHANGED &&
                $request->identity->signatureFingerprint === null) {
                throw new DomainException('Preservation policy requires trusted signature fingerprint');
            }
            if ($previous !== null && $stage->revisionPolicy === RevisionPolicy::PRESERVE_UNCHANGED &&
                $previous->identity->signatureFingerprint !== null &&
                hash_equals($previous->identity->signatureFingerprint, $request->identity->signatureFingerprint) &&
                $previous->identity->makerId === $request->identity->makerId) {
                $old = $this->assignments->findForStage($previous->identity->workspaceId, $previous->identity->id, $key)
                    ?? throw new DomainException('Predecessor assignment is missing');
                // A change in scope, role resolution or membership invalidates all carry-forward.
                $slots = static function (ApprovalAssignmentSnapshot $assignment): array {
                    $result = [];
                    foreach ($assignment->slots as $slot) {
                        $result[$slot->principalId] = $slot->weight;
                    }
                    ksort($result, SORT_STRING);

                    return $result;
                };
                if ($old->scopeKey === $frozen->scopeKey && $slots($old) === $slots($frozen) &&
                    $this->samePositions($old->positionActors, $frozen->positionActors)) {
                    foreach ($previous->decisionsForStage($key) as $decision) {
                        if ($decision->vote !== Vote::APPROVE || $decision->isDelegated()) {
                            continue;
                        }
                        $this->assertDirectSlot($request, $stage, $frozen, $facts, $decision->actorId, $now);
                        $request->recordDecision(new ApprovalDecision(
                            id: $this->ids->nextDecisionId(), stageKey: $key,
                            principalId: $decision->principalId, actorId: $decision->actorId,
                            vote: Vote::APPROVE, decidedAt: $now, reasonCode: $decision->reasonCode,
                            retainedFromDecisionId: $decision->id,
                            originalDecidedAt: $decision->originalDecidedAt ?? $decision->decidedAt,
                            automatic: $decision->automatic,
                        ));
                    }
                }
            }
            $actor = $request->identity->requesterId;
            $principals = array_map(static fn (ApprovalSlot $slot): string => $slot->principalId, $frozen->slots);
            if ($stage->requesterAutoSign && in_array($actor, $principals, true) &&
                ! array_key_exists($actor, $request->votesForStage($key))) {
                $this->access->assertCanVote($request->identity, $key, $actor);
                $this->assertDirectSlot($request, $stage, $frozen, $facts, $actor, $now);
                $request->recordDecision(new ApprovalDecision(
                    id: $this->ids->nextDecisionId(), stageKey: $key,
                    principalId: $actor, actorId: $actor, vote: Vote::APPROVE,
                    decidedAt: $now, reasonCode: 'REQUESTER_AUTO_SIGNATURE', automatic: true,
                ));
            }
            if ($request->votesForStage($key) !== []) {
                $this->evaluateActiveStage($request, $workflow, $key, $frozen, $facts, $now);
            }
        }
    }

    private function samePositions(array $old, array $new): bool
    {
        ksort($old, SORT_STRING);
        ksort($new, SORT_STRING);

        return $old === $new;
    }

    private function assertDirectSlot(
        ApprovalRequest $request,
        CompiledStage $stage,
        ApprovalAssignmentSnapshot $assignment,
        StageData $facts,
        string $actor,
        DateTimeImmutable $now,
    ): void {
        $principals = array_map(static fn (ApprovalSlot $slot): string => $slot->principalId, $assignment->slots);
        $plan = (new ParallelCoordinator)->plan(new CoordinationContext(
            true, $principals, $request->votesForStage($stage->key),
        ));
        if (! $plan->canAct($actor) || ! ($facts->directory->find($actor)?->active ?? false)) {
            throw new DomainException('Actor has no actionable direct approval slot');
        }
        $this->evaluator->assessVote($request, $stage, $facts, $actor, $actor, $now);
    }

    private function evaluateActiveStage(
        ApprovalRequest $request,
        CompiledWorkflow $workflow,
        string $stageKey,
        ApprovalAssignmentSnapshot $assignment,
        StageData $facts,
        DateTimeImmutable $now,
    ): void {
        $stage = $workflow->stage($stageKey);
        $this->assertExceptionFactsUnchanged($request, $stage, $facts, $now);
        $assessment = $this->evaluator->evaluate(
            $request, $stage, $assignment, $facts, $now
        );
        if ($assessment->authorization === AuthorizationOutcome::REVIEW_REQUIRED &&
            $this->exceptionRegistrar === null) {
            throw new DomainException('Automated REVIEW requires durable exception-review registration');
        }
        $request->evaluateStage($stageKey, $assessment, $now);
    }

    private function wasActivatedInCurrentCommand(ApprovalRequest $request, string $stageKey): bool
    {
        foreach ($request->uncommittedEvents() as $event) {
            if ($event instanceof ApprovalDomainEvent && $event->type === 'STAGE_ACTIVE' && $event->stageKey === $stageKey) {
                return true;
            }
        }

        return false;
    }

    private function assertFactsWorkspace(ApprovalRequest $request, StageData $facts): void
    {
        if ($facts->directory->workspaceId !== $request->identity->workspaceId) {
            throw new DomainException('Trusted organization directory workspace mismatch');
        }
    }

    private function assertRuntimeMatchesSnapshot(
        ApprovalRequest $request,
        ApprovalAssignmentSnapshot $frozen,
        StageData $facts,
        string $stageKey,
    ): void {
        $this->assertFactsWorkspace($request, $facts);
        if ($request->identity->signatureFingerprint !== null &&
            ($facts->signatureFingerprint === null || ! hash_equals($request->identity->signatureFingerprint, $facts->signatureFingerprint))) {
            throw new DomainException('Protected signature facts changed during approval');
        }
        if (
            $frozen->requestId !== $request->identity->id ||
            $frozen->stageKey !== $stageKey ||
            $frozen->workspaceId !== $request->identity->workspaceId ||
            $frozen->workflowVersionId !== $request->identity->workflowVersionId ||
            $frozen->scopeKey !== $facts->scopeKey
        ) {
            throw new DomainException('Frozen assignment scope or workflow identity mismatch');
        }
    }

    private function assertExceptionFactsUnchanged(
        ApprovalRequest $request,
        CompiledStage $stage,
        StageData $facts,
        DateTimeImmutable $at,
    ): void {
        if ($this->exceptionRegistrar !== null) {
            $this->exceptionRegistrar->assertUnchanged($request, $stage, $facts, $at);
        }
    }

    private function synchronizeExceptionReviews(
        ApprovalRequest $request,
        CompiledWorkflow $workflow,
        DateTimeImmutable $at,
    ): void {
        if ($this->exceptionRegistrar !== null) {
            $this->exceptionRegistrar->synchronize($request, $workflow, $at);
        }
    }

    /**
     * Receipt fingerprint intentionally includes exact operation and payload.
     * No client-supplied timestamps, eligibility facts or rule evaluation results.
     */
    private function fingerprint(string $type, array $data): string
    {
        return hash('sha256', json_encode([$type, $data], JSON_THROW_ON_ERROR));
    }

    private function replay(
        string $workspaceId,
        string $key,
        string $fingerprint,
        ?ApprovalRequest $authorizedRequest = null,
        ?SubmitApproval $submission = null,
        ?string $predecessorId = null,
    ): ?ApprovalOperationResult {
        $receipt = $this->receipts->find($workspaceId, $key);
        if ($receipt === null) {
            return null;
        }
        if ($receipt->workspaceId !== $workspaceId || $receipt->commandKey !== $key ||
            ! hash_equals($receipt->requestFingerprint, $fingerprint)) {
            throw new DomainException('Idempotency key was reused for a different command');
        }
        if ($authorizedRequest !== null) {
            if ($receipt->resultRequestId !== $authorizedRequest->identity->id) {
                throw new DomainException('Command receipt references a different approval');
            }

            return new ApprovalOperationResult($authorizedRequest->identity->id, $authorizedRequest->status(), replayed: true);
        }

        $stored = $this->requests->findForUpdate($workspaceId, $receipt->resultRequestId)
            ?? throw new DomainException('Command receipt points to missing approval request');

        $identity = $stored->snapshot->identity;
        if ($submission === null ||
            $identity->workspaceId !== $submission->workspaceId ||
            $identity->workflowKey !== $submission->workflowKey ||
            $identity->subjectType !== $submission->subjectType ||
            $identity->subjectId !== $submission->subjectId ||
            $identity->requesterId !== $submission->actorId ||
            $identity->predecessorId !== $predecessorId ||
            $identity->id !== $receipt->resultRequestId) {
            throw new DomainException('Command receipt references a different submission');
        }

        return new ApprovalOperationResult(
            $receipt->resultRequestId, $stored->snapshot->status, replayed: true
        );
    }

    private function saveReceipt(string $workspaceId, string $key, string $fingerprint, string $requestId): void
    {
        $this->receipts->insert(new CommandReceipt($workspaceId, $key, $fingerprint, $requestId));
    }
}
