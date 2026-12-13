<?php

namespace Tetranyble\Approval\Domain\Request;

use DateInterval;
use DateTimeImmutable;
use DomainException;
use Tetranyble\Approval\Domain\Authorization\AuthorizationMode;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\Rejection\VetoReview;
use Tetranyble\Approval\Domain\Routing\RoutingFacts;
use Tetranyble\Approval\Domain\Routing\RoutingSnapshot;
use Tetranyble\Approval\Domain\Routing\StageState;
use Tetranyble\Approval\Domain\Routing\WorkflowGraph;
use Tetranyble\Approval\Domain\Routing\WorkflowRouter;
use Tetranyble\Approval\Domain\Timeout\TimeoutActionType;
use Tetranyble\Approval\Domain\Timeout\TimeoutPolicy;

class ApprovalRequest
{
    /** @var array<string, ApprovalDecision> */
    private array $decisionsById = [];

    /**
     * [stageKey][principalId] => decisionId
     *
     * @var array<string, array<string, string>>
     */
    private array $byStagePrincipal = [];

    /**
     * [stageKey][actorId] => decisionId
     *
     * @var array<string, array<string, string>>
     */
    private array $byStageActor = [];

    /**
     * [stageKey] => ordered decision IDs
     *
     * @var array<string, list<string>>
     */
    private array $decisionIdsByStage = [];

    /** @var array<string, ApprovalExceptionReview> One review per stage. */
    private array $exceptionReviewsByStage = [];

    /** @var array<string, array<string, ApprovalVetoReview>> Stage => reviewer => immutable review. */
    private array $vetoReviewsByStage = [];

    /** @var array<string, bool> Globally unique review IDs within request. */
    private array $vetoReviewIds = [];

    private ApprovalRequestStatus $status =
        ApprovalRequestStatus::IN_PROGRESS;

    /** @var array<string, StageState> */
    private array $states = [];

    /** @var array<string, DateTimeImmutable> */
    private array $activatedAt = [];

    /** @var array<string, DateTimeImmutable> */
    private array $expiryAt = [];

    /** @var list<ApprovalEvent> */
    private array $uncommittedEvents = [];

    private int $revision = 0;

    private ?DateTimeImmutable $lastChangedAt = null;

    private function __construct(
        public readonly ApprovalRequestIdentity $identity,
        private readonly WorkflowGraph $graph,
        private readonly RoutingFacts $frozenRoutingFacts,
        private readonly ApprovalStateMachine $machine,
        private readonly WorkflowRouter $router,
        private readonly array $timeoutPoliciesByStage,
        private readonly array $authorizationModesByStage,
        private readonly ?string $workflowContentHash,
    ) {
        foreach ($graph->stageIds() as $key) {
            $this->states[$key] = StageState::WAITING;
        }

        foreach ($authorizationModesByStage as $key => $mode) {
            if (
                ! is_string($key) ||
                ! array_key_exists($key, $this->states) ||
                ! $mode instanceof AuthorizationMode
            ) {
                throw new \InvalidArgumentException(
                    'Invalid stage authorization mode binding'
                );
            }
        }

        foreach ($timeoutPoliciesByStage as $key => $policy) {
            if (
                ! is_string($key) ||
                ! array_key_exists($key, $this->states) ||
                ! $policy instanceof TimeoutPolicy
            ) {
                throw new \InvalidArgumentException(
                    'Invalid stage timeout policy binding'
                );
            }
        }
        if (
            $workflowContentHash !== null &&
            ! preg_match(
                '/^[0-9a-f]{64}$/D',
                $workflowContentHash
            )
        ) {
            throw new \InvalidArgumentException(
                'Invalid workflow content hash'
            );
        }
    }

    /**
     * Submit a new approval request and activate its
     * initial workflow stages.
     */
    public static function submit(
        ApprovalRequestIdentity $identity,
        WorkflowGraph $graph,
        RoutingFacts $frozenRoutingFacts,
        DateTimeImmutable $at,
        array $timeoutPoliciesByStage = [],
        array $authorizationModesByStage = [],
        ?ApprovalStateMachine $machine = null,
        ?WorkflowRouter $router = null,
        ?string $workflowContentHash = null,
    ): self {
        $request = new self(
            $identity,
            $graph,
            $frozenRoutingFacts,
            $machine ?? new ApprovalStateMachine,
            $router ?? new WorkflowRouter,
            $timeoutPoliciesByStage,
            $authorizationModesByStage,
            $workflowContentHash
        );

        // Preflight routing before modifying the aggregate.
        [$transitions, $completed] = $request->routingPlan(
            $request->states
        );

        if ($completed) {
            throw new DomainException(
                'Submission cannot authorize an unreviewed workflow'
            );
        }

        $request->emit('REQUEST_SUBMITTED', $at);
        if ($identity->predecessorId !== null) {
            $request->emit('REQUEST_RESUBMITTED', $at);
        }
        $request->applyRouting($transitions, $at);

        return $request;
    }

    /**
     * Apply trusted stage evaluation results.
     *
     * Returns false if the stage must remain active.
     *
     * The application orchestrator must load and
     * evaluate authoritative decisions before calling.
     */
    public function evaluateStage(
        string $stageKey,
        StageEvaluation $evaluation,
        DateTimeImmutable $at,
    ): bool {
        $this->requireActiveStage($stageKey);
        $this->assertChronological($at);

        // A runtime assessment cannot replace the
        // authorization mode of the published workflow.
        $configuredMode = $this
            ->authorizationModesByStage[$stageKey]
            ?? AuthorizationMode::MANUAL;

        if ($evaluation->mode !== $configuredMode) {
            throw new DomainException(
                'Evaluation authorization mode differs '
                .'from frozen workflow'
            );
        }

        // Expiry is enforced even if a scheduler
        // has not yet processed the deadline.
        if (
            isset($this->expiryAt[$stageKey]) &&
            $at >= $this->expiryAt[$stageKey]
        ) {
            throw new DomainException(
                'Stage deadline passed; apply expiry '
                .'before accepting decisions'
            );
        }

        $outcome = $evaluation->terminalStageState();

        if ($outcome === null) {
            return false;
        }
        /**
         * This is a minimum aggregate-level guard, not full quorum validation.
         *
         * It prevents the obviously invalid situation where a manual stage is completed with zero recorded approvals.
         *
         * The full safeguard will require the orchestrator to derive StageEvaluation from the frozen decision configuration
         * and current aggregate snapshot. We must also bind each evaluation to its decision revision to prevent stale results.
         */
        if (
            $outcome === StageState::APPROVED &&
            $configuredMode !== AuthorizationMode::RULE_BASED &&
            ! in_array(
                Vote::APPROVE,
                $this->votesForStage($stageKey),
                true
            )
        ) {
            throw new DomainException(
                'Human approval needs a recorded positive vote'
            );
        }

        $this->machine->assertStageTransition(
            StageState::ACTIVE,
            $outcome
        );

        if ($outcome === StageState::REJECTED) {
            $this->transitionStage(
                $stageKey,
                StageState::REJECTED,
                $at
            );

            $this->transitionRequest(
                ApprovalRequestStatus::REJECTED,
                $at
            );

            return true;
        }

        // Simulate the new stage state before making
        // any changes to the aggregate.
        $candidateStates = $this->states;
        $candidateStates[$stageKey] = StageState::APPROVED;

        [$transitions, $completed] = $this->routingPlan(
            $candidateStates
        );

        $this->transitionStage(
            $stageKey,
            StageState::APPROVED,
            $at
        );

        $this->applyRouting($transitions, $at);

        if ($completed) {
            $this->transitionRequest(
                ApprovalRequestStatus::AUTHORIZED,
                $at
            );
        }

        return true;
    }

    /**
     * Expire a stage according to its frozen
     * published timeout configuration.
     */
    public function expireStage(
        string $stageKey,
        DateTimeImmutable $at
    ): void {
        $this->requireActiveStage($stageKey);
        $this->assertChronological($at);

        $deadline = $this->expiryAt[$stageKey] ?? null;

        if ($deadline === null || $at < $deadline) {
            throw new DomainException(
                'Stage expiration is not due'
            );
        }

        $this->transitionStage(
            $stageKey,
            StageState::EXPIRED,
            $at
        );

        $this->transitionRequest(
            ApprovalRequestStatus::EXPIRED,
            $at
        );
    }

    /**
     * Cancellation permission is checked by the
     * application service before invoking this method.
     */
    public function cancel(
        string $reasonCode,
        DateTimeImmutable $at
    ): void {
        $this->requireInProgress();
        $this->assertChronological($at);

        if (! preg_match(
            '/^[A-Z][A-Z0-9_]{0,79}$/D',
            $reasonCode
        )) {
            throw new \InvalidArgumentException(
                'Invalid cancellation reason code'
            );
        }

        $this->transitionRequest(
            ApprovalRequestStatus::CANCELLED,
            $at,
            $reasonCode
        );
    }

    public function requestRevision(
        string $stageKey,
        string $actorId,
        RevisionDisposition $disposition,
        string $comment,
        DateTimeImmutable $at,
    ): void {
        $this->requireActiveStage($stageKey);
        $this->assertChronological($at);
        if (trim($actorId) === '' || trim($comment) === '' || strlen($comment) > 2000 ||
            isset($this->byStageActor[$stageKey][$actorId]) ||
            isset($this->byStagePrincipal[$stageKey][$actorId]) ||
            ($this->stageExpiryAt($stageKey) !== null && $at >= $this->stageExpiryAt($stageKey))) {
            throw new DomainException('Revision requires an outstanding decision and a valid comment before expiry');
        }
        $status = ApprovalRequestStatus::from($disposition->value);
        $this->machine->assertRequestTransition($this->status, $status);
        $this->status = $status;
        $this->recordEvent(new ApprovalDomainEvent(
            $this->identity->id, 'REQUEST_'.$status->value, $at, $stageKey,
            actorId: $actorId, comment: $comment,
        ), $at);
    }

    public function status(): ApprovalRequestStatus
    {
        return $this->status;
    }

    public function stageState(string $key): StageState
    {
        if (! array_key_exists($key, $this->states)) {
            throw new \InvalidArgumentException(
                "Unknown approval stage: {$key}"
            );
        }

        return $this->states[$key];
    }

    /** @return array<string, StageState> */
    public function stageStates(): array
    {
        return $this->states;
    }

    public function stageActivatedAt(
        string $stageKey
    ): ?DateTimeImmutable {
        $this->stageState($stageKey);

        return $this->activatedAt[$stageKey] ?? null;
    }

    public function stageExpiryAt(
        string $stageKey
    ): ?DateTimeImmutable {
        $this->stageState($stageKey);

        return $this->expiryAt[$stageKey] ?? null;
    }

    public function stageInstanceId(
        string $stageKey
    ): string {
        $this->stageState($stageKey);

        return $this->identity->id.':'.$stageKey;
    }

    public function revision(): int
    {
        return $this->revision;
    }

    /**
     * @return list<ApprovalEvent>
     */
    public function uncommittedEvents(): array
    {
        return $this->uncommittedEvents;
    }

    private function requireInProgress(): void
    {
        if (
            $this->status !==
            ApprovalRequestStatus::IN_PROGRESS
        ) {
            throw new DomainException(
                'Approval request is terminal'
            );
        }
    }

    private function requireActiveStage(
        string $key
    ): void {
        $this->requireInProgress();

        if (
            $this->stageState($key) !==
            StageState::ACTIVE
        ) {
            throw new DomainException(
                "Stage is not active: {$key}"
            );
        }
    }

    /**
     * @param  array<string, StageState>  $candidateStates
     * @return array{list, bool}
     */
    private function routingPlan(
        array $candidateStates
    ): array {
        $plan = $this->router->plan(
            $this->graph,
            new RoutingSnapshot($candidateStates),
            $this->frozenRoutingFacts,
        );

        // Apply proposed transitions only to the
        // temporary state map for validation.
        foreach ($plan as $transition) {
            $this->machine->assertStageTransition(
                $candidateStates[$transition->stageId],
                $transition->to
            );

            $candidateStates[$transition->stageId] =
                $transition->to;
        }

        $hasActive = in_array(
            StageState::ACTIVE,
            $candidateStates,
            true
        );

        $allResolved = ! array_filter(
            $candidateStates,
            static fn (StageState $state): bool => ! in_array($state, [
                StageState::APPROVED,
                StageState::SKIPPED,
            ], true)
        );

        // Find the leaf stages in the workflow DAG.
        $usedAsDependency = [];

        foreach (
            $this->graph->inDependencyOrder() as $stage
        ) {
            foreach ($stage->dependencies as $dependency) {
                $usedAsDependency[$dependency->stageId] = true;
            }
        }

        // Conservative v1 completion rule:
        // every DAG leaf is a required completion gate.
        $allLeavesApproved = true;

        foreach ($this->graph->stageIds() as $key) {
            if (
                ! isset($usedAsDependency[$key]) &&
                $candidateStates[$key] !== StageState::APPROVED
            ) {
                $allLeavesApproved = false;
            }
        }

        $completed = $allResolved && $allLeavesApproved;

        // Never authorize an entirely skipped workflow
        // or one with an unsatisfied terminal stage.
        if (! $completed && ! $hasActive) {
            throw new DomainException(
                'Workflow has no actionable stage '
                .'and no valid completion path'
            );
        }

        return [$plan, $completed];
    }

    /** @param list $plan */
    private function applyRouting(
        array $plan,
        DateTimeImmutable $at
    ): void {
        foreach ($plan as $transition) {
            $this->transitionStage(
                $transition->stageId,
                $transition->to,
                $at
            );
        }
    }

    private function transitionStage(
        string $key,
        StageState $to,
        DateTimeImmutable $at
    ): void {
        $from = $this->stageState($key);

        $this->machine->assertStageTransition(
            $from,
            $to
        );

        $this->states[$key] = $to;

        if ($to === StageState::ACTIVE) {
            $this->activatedAt[$key] = $at;

            // Freeze the actual expiry deadline
            // when this stage becomes active.
            $policy = $this
                ->timeoutPoliciesByStage[$key] ?? null;

            foreach ($policy?->actions() ?? [] as $action) {
                if (
                    $action->type ===
                    TimeoutActionType::EXPIRE
                ) {
                    $this->expiryAt[$key] = $at->add(
                        new DateInterval(
                            'PT'.$action->afterSeconds.'S'
                        )
                    );
                }
            }
        }

        $this->emit(
            'STAGE_'.$to->value,
            $at,
            $key
        );
    }

    private function transitionRequest(
        ApprovalRequestStatus $to,
        DateTimeImmutable $at,
        ?string $reasonCode = null
    ): void {
        $this->machine->assertRequestTransition(
            $this->status,
            $to
        );

        $this->status = $to;

        $this->emit(
            'REQUEST_'.$to->value,
            $at,
            reasonCode: $reasonCode
        );
    }

    private function assertChronological(
        DateTimeImmutable $at
    ): void {
        if (
            $this->lastChangedAt !== null &&
            $at < $this->lastChangedAt
        ) {
            throw new DomainException(
                'State changes cannot be backdated'
            );
        }
    }

    /**
     * Called only after the application orchestrator
     * verifies assignment, coordination, delegation,
     * authorization and separation of duties.
     *
     * Returns true when a decision is newly recorded.
     * Returns false for an exact idempotent replay.
     */
    public function recordDecision(
        ApprovalDecision $decision
    ): bool {
        $existing = $this->decisionsById[
        $decision->id
        ] ?? null;

        // Handle retries before checking stage status.
        // A completed stage can still receive a replay
        // of a previously accepted command.
        if ($existing !== null) {
            if ($existing->sameCommandAs($decision)) {
                return false;
            }

            throw new DomainException(
                'Decision ID was reused with different content'
            );
        }

        if (($decision->automatic && $decision->actorId !== $this->identity->requesterId) ||
            ($decision->retainedFromDecisionId !== null && $this->identity->predecessorId === null)) {
            throw new DomainException('Signature provenance disagrees with request identity');
        }
        $stageKey = $decision->stageKey;

        $reviewer = $this->exceptionReviewsByStage[$stageKey]->reviewerId ?? null;
        if ($reviewer !== null && ($decision->actorId === $reviewer || $decision->principalId === $reviewer)) {
            throw new DomainException('An exception reviewer cannot also exercise a stage voting slot');
        }
        foreach ($this->vetoReviewsByStage[$stageKey] ?? [] as $vetoReviewer => $review) {
            if ($decision->actorId === $vetoReviewer || $decision->principalId === $vetoReviewer) {
                throw new DomainException('Veto reviewer cannot exercise a stage voting slot');
            }
        }

        $this->requireActiveStage($stageKey);

        $this->assertChronological(
            $decision->decidedAt
        );

        // A decision cannot predate stage activation.
        $activatedAt = $this->activatedAt[
        $stageKey
        ] ?? null;

        if (
            $activatedAt === null ||
            $decision->decidedAt < $activatedAt
        ) {
            throw new DomainException(
                'Decision predates stage activation'
            );
        }

        // Enforce expiry synchronously.
        if (
            isset($this->expiryAt[$stageKey]) &&
            $decision->decidedAt >=
            $this->expiryAt[$stageKey]
        ) {
            throw new DomainException(
                'Cannot record a decision after stage expiry'
            );
        }

        // Pure automated stages do not accept
        // human voting decisions.
        $mode = $this->authorizationModesByStage[
        $stageKey
        ] ?? AuthorizationMode::MANUAL;

        if ($mode === AuthorizationMode::RULE_BASED) {
            throw new DomainException(
                'Rule-based stage does not accept human votes'
            );
        }

        // One decision per original approval slot.
        if (isset(
            $this->byStagePrincipal[$stageKey][$decision->principalId]
        )) {
            throw new DomainException(
                'Approval slot already has a recorded decision'
            );
        }

        // One actual actor per stage.
        if (isset(
            $this->byStageActor[$stageKey][$decision->actorId]
        )) {
            throw new DomainException(
                'Actual actor already voted in this stage'
            );
        }

        // All domain validation has passed.
        // Mutate the aggregate.
        $this->decisionsById[$decision->id] =
            $decision;

        $this->byStagePrincipal[$stageKey][$decision->principalId] =
            $decision->id;

        $this->byStageActor[$stageKey][$decision->actorId] =
            $decision->id;

        $this->decisionIdsByStage[$stageKey][] =
            $decision->id;

        // Store an event for subsequent durable
        // persistence and audit integration.
        $this->recordEvent(
            ApprovalDecisionRecorded::fromDecision(
                $this->identity->id,
                $decision
            ),
            $decision->decidedAt,
        );

        return true;
    }

    private function recordEvent(
        ApprovalEvent $event,
        DateTimeImmutable $at
    ): void {
        $this->assertChronological($at);

        $this->lastChangedAt = $at;

        $this->revision++;

        $this->uncommittedEvents[] = $event;
    }

    private function emit(
        string $type,
        DateTimeImmutable $at,
        ?string $stageKey = null,
        ?string $reasonCode = null
    ): void {
        $this->recordEvent(
            new ApprovalDomainEvent(
                $this->identity->id,
                $type,
                $at,
                $stageKey,
                $reasonCode
            ),
            $at
        );
    }

    /**
     * @return list<ApprovalDecision>
     */
    public function decisionsForStage(
        string $stageKey
    ): array {
        $this->stageState($stageKey);

        return array_map(
            fn (string $id): ApprovalDecision => $this->decisionsById[$id],

            $this->decisionIdsByStage[
            $stageKey
            ] ?? []
        );
    }

    /**
     * Votes keyed by original approval-slot owner.
     *
     * @return array<string, Vote>
     */
    public function votesForStage(
        string $stageKey
    ): array {
        $votes = [];

        foreach (
            $this->decisionsForStage($stageKey) as $decision
        ) {
            $votes[$decision->principalId] =
                $decision->vote;
        }

        return $votes;
    }

    /**
     * Original principal => actual actor.
     *
     * @return array<string, string>
     */
    public function recordedActorsForStage(
        string $stageKey
    ): array {
        $actors = [];

        foreach (
            $this->decisionsForStage($stageKey) as $decision
        ) {
            $actors[$decision->principalId] =
                $decision->actorId;
        }

        return $actors;
    }

    /** Record a pre-authorized exception decision; normal business approval remains independent. */
    public function recordExceptionReview(ApprovalExceptionReview $review): bool
    {
        $existing = $this->exceptionReviewsByStage[$review->stageKey] ?? null;
        if ($existing !== null) {
            if ($existing->sameCommandAs($review)) {
                return false;
            }
            throw new DomainException('Stage exception review has already been decided');
        }
        $this->requireActiveStage($review->stageKey);
        $this->assertChronological($review->reviewedAt);
        if (($this->authorizationModesByStage[$review->stageKey] ?? AuthorizationMode::MANUAL) === AuthorizationMode::MANUAL) {
            throw new DomainException('Manual-only stage cannot receive an automated exception review');
        }
        $activatedAt = $this->activatedAt[$review->stageKey] ?? null;
        if ($activatedAt === null || $review->reviewedAt < $activatedAt) {
            throw new DomainException('Exception review predates stage activation');
        }
        if (isset($this->expiryAt[$review->stageKey]) && $review->reviewedAt >= $this->expiryAt[$review->stageKey]) {
            throw new DomainException('Exception review is past stage deadline');
        }
        if ($review->reviewerId === $this->identity->requesterId || $review->reviewerId === $this->identity->makerId) {
            throw new DomainException('Requester or maker cannot review their own automation exception');
        }
        foreach ($this->decisionsForStage($review->stageKey) as $decision) {
            if ($decision->actorId === $review->reviewerId || $decision->principalId === $review->reviewerId) {
                throw new DomainException('Exception reviewer must be independent of the stage approvers');
            }
        }
        $this->exceptionReviewsByStage[$review->stageKey] = $review;
        $this->recordEvent(ApprovalExceptionReviewRecorded::fromReview($this->identity->id, $review), $review->reviewedAt);

        return true;
    }

    public function exceptionReviewForStage(string $stageKey): ?ApprovalExceptionReview
    {
        $this->stageState($stageKey);

        return $this->exceptionReviewsByStage[$stageKey] ?? null;
    }

    /** A veto review is governance evidence, never a quorum vote. */
    public function recordVetoReview(ApprovalVetoReview $review): bool
    {
        $this->stageState($review->stageKey);
        $existing = $this->vetoReviewsByStage[$review->stageKey][$review->reviewerId] ?? null;
        if ($existing !== null) {
            if ($existing->sameCommandAs($review)) {
                return false;
            }
            throw new DomainException('Veto reviewer cannot change an immutable review');
        }
        if (isset($this->vetoReviewIds[$review->id])) {
            throw new DomainException('Veto review identifier was reused');
        }
        $this->requireActiveStage($review->stageKey);
        $this->assertChronological($review->reviewedAt);
        $activated = $this->activatedAt[$review->stageKey] ?? null;
        if ($activated === null || $review->reviewedAt < $activated ||
            (isset($this->expiryAt[$review->stageKey]) && $review->reviewedAt >= $this->expiryAt[$review->stageKey])) {
            throw new DomainException('Veto review outside active stage window');
        }
        if ($review->reviewerId === $this->identity->requesterId ||
            $review->reviewerId === $this->identity->makerId) {
            throw new DomainException('Maker/requester cannot review their own request');
        }
        foreach ($this->decisionsForStage($review->stageKey) as $decision) {
            if ($decision->actorId === $review->reviewerId || $decision->principalId === $review->reviewerId) {
                throw new DomainException('Veto reviewer cannot also have voted in the same stage');
            }
        }
        $this->vetoReviewsByStage[$review->stageKey][$review->reviewerId] = $review;
        $this->vetoReviewIds[$review->id] = true;
        $this->recordEvent(ApprovalVetoReviewRecorded::fromReview($this->identity->id, $review), $review->reviewedAt);

        return true;
    }

    /** @return array<string, VetoReview> */
    public function vetoReviewsForStage(string $stageKey): array
    {
        $this->stageState($stageKey);
        $reviews = [];
        foreach ($this->vetoReviewsByStage[$stageKey] ?? [] as $reviewer => $evidence) {
            $reviews[$reviewer] = $evidence->decision;
        }

        return $reviews;
    }

    /** @return list<ApprovalVetoReview> */
    public function allVetoReviews(): array
    {
        $reviews = [];
        foreach ($this->vetoReviewsByStage as $stageReviews) {
            array_push($reviews, ...array_values($stageReviews));
        }

        return $reviews;
    }

    public function snapshot(): ApprovalRequestSnapshot
    {
        if (
            $this->workflowContentHash === null ||
            $this->lastChangedAt === null
        ) {
            throw new DomainException(
                'Only compiled, initialized workflows can be persisted'
            );
        }

        return new ApprovalRequestSnapshot(
            identity: $this->identity,
            workflowContentHash: $this->workflowContentHash,
            routingFacts: $this->frozenRoutingFacts,
            status: $this->status,
            stageStates: $this->states,
            activatedAt: $this->activatedAt,
            expiryAt: $this->expiryAt,
            decisions: array_values($this->decisionsById),
            exceptionReviews: array_values($this->exceptionReviewsByStage),
            vetoReviews: $this->allVetoReviews(),
            domainRevision: $this->revision,
            lastChangedAt: $this->lastChangedAt,
        );
    }

    public static function restore(
        ApprovalRequestSnapshot $snapshot,
        WorkflowGraph $graph,
        array $timeoutPoliciesByStage,
        array $authorizationModesByStage,
        ?ApprovalStateMachine $machine = null,
        ?WorkflowRouter $router = null,
        array $vetoReviewersByStage = [],
    ): self {
        $request = new self(
            $snapshot->identity,
            $graph,
            $snapshot->routingFacts,
            $machine ?? new ApprovalStateMachine,
            $router ?? new WorkflowRouter,
            $timeoutPoliciesByStage,
            $authorizationModesByStage,
            $snapshot->workflowContentHash
        );

        // The stored stages must match the published graph.
        $expected = $graph->stageIds();
        $actual = array_keys($snapshot->stageStates);

        sort($expected, SORT_STRING);
        sort($actual, SORT_STRING);

        if ($expected !== $actual) {
            throw new DomainException(
                'Stored stage set does not match published workflow graph'
            );
        }

        // Verify activation and frozen expiry timestamps.
        foreach ($snapshot->stageStates as $key => $state) {
            $activation = $snapshot->activatedAt[$key] ?? null;
            $expiry = $snapshot->expiryAt[$key] ?? null;

            $wasActivated = in_array($state, [
                StageState::ACTIVE,
                StageState::APPROVED,
                StageState::REJECTED,
                StageState::EXPIRED,
            ], true);

            if ($wasActivated !== ($activation !== null)) {
                throw new DomainException(
                    "Inconsistent activation for {$key}"
                );
            }

            if (
                $activation !== null &&
                $activation > $snapshot->lastChangedAt
            ) {
                throw new DomainException(
                    "Future activation for {$key}"
                );
            }

            if ($expiry !== null && $activation === null) {
                throw new DomainException(
                    "Expiry deadline without activation for {$key}"
                );
            }

            $expectedExpiry = null;

            if ($activation !== null) {
                foreach (
                    ($timeoutPoliciesByStage[$key] ?? null)?->actions()
                    ?? [] as $scheduled
                ) {
                    if (
                        $scheduled->type ===
                        TimeoutActionType::EXPIRE
                    ) {
                        $expectedExpiry = $activation->add(
                            new DateInterval(
                                'PT'.$scheduled->afterSeconds.'S'
                            )
                        );
                    }
                }
            }

            if (
                ($expiry?->format('U.u') ?? null)
                !==
                ($expectedExpiry?->format('U.u') ?? null)
            ) {
                throw new DomainException(
                    "Stored expiry differs from frozen policy for {$key}"
                );
            }

            if (
                $state === StageState::EXPIRED &&
                (
                    $expiry === null ||
                    $snapshot->lastChangedAt < $expiry
                )
            ) {
                throw new DomainException(
                    "Invalid expired stage: {$key}"
                );
            }
        }

        // Rebuild decision indexes without recording events.
        foreach ($snapshot->decisions as $decision) {
            $stage = $decision->stageKey;

            if (
                ! array_key_exists($stage, $snapshot->stageStates) ||
                ! in_array(
                    $snapshot->stageStates[$stage],
                    [
                        StageState::ACTIVE,
                        StageState::APPROVED,
                        StageState::REJECTED,
                        StageState::EXPIRED,
                    ],
                    true
                )
            ) {
                throw new DomainException(
                    'Decision belongs to an unactivated stage'
                );
            }

            if (
                ($authorizationModesByStage[$stage]
                    ?? AuthorizationMode::MANUAL)
                === AuthorizationMode::RULE_BASED
            ) {
                throw new DomainException(
                    'Human decision recorded for automated-only stage'
                );
            }

            if (
                $decision->decidedAt <
                $snapshot->activatedAt[$stage] ||
                $decision->decidedAt > $snapshot->lastChangedAt
            ) {
                throw new DomainException(
                    'Decision outside stored stage timeline'
                );
            }

            if (
                isset($snapshot->expiryAt[$stage]) &&
                $decision->decidedAt >=
                $snapshot->expiryAt[$stage]
            ) {
                throw new DomainException(
                    'Stored decision occurred after expiration'
                );
            }

            if (
                isset($request->decisionsById[$decision->id]) ||
                isset(
                    $request->byStagePrincipal[$stage][$decision->principalId]
                ) ||
                isset(
                    $request->byStageActor[$stage][$decision->actorId]
                )
            ) {
                throw new DomainException(
                    'Duplicate decision ID, principal or actor in snapshot'
                );
            }

            $request->decisionsById[$decision->id] = $decision;

            $request->byStagePrincipal[$stage][$decision->principalId] =
                $decision->id;

            $request->byStageActor[$stage][$decision->actorId] =
                $decision->id;

            $request->decisionIdsByStage[$stage][] =
                $decision->id;
        }

        // Rebuild immutable exception reviewer evidence without emitting events.
        $reviewIds = [];
        foreach ($snapshot->exceptionReviews as $review) {
            $key = $review->stageKey;
            if (! array_key_exists($key, $snapshot->stageStates) ||
                ! in_array($snapshot->stageStates[$key], [StageState::ACTIVE, StageState::APPROVED, StageState::REJECTED, StageState::EXPIRED], true) ||
                ($authorizationModesByStage[$key] ?? AuthorizationMode::MANUAL) === AuthorizationMode::MANUAL ||
                isset($request->exceptionReviewsByStage[$key]) || isset($reviewIds[$review->id])) {
                throw new DomainException('Invalid or repeated stored exception review');
            }
            if ($review->reviewedAt < $snapshot->activatedAt[$key] || $review->reviewedAt > $snapshot->lastChangedAt ||
                (isset($snapshot->expiryAt[$key]) && $review->reviewedAt >= $snapshot->expiryAt[$key])) {
                throw new DomainException('Stored exception review is outside its stage lifetime');
            }
            if ($review->reviewerId === $snapshot->identity->makerId || $review->reviewerId === $snapshot->identity->requesterId) {
                throw new DomainException('Stored exception review violates maker/requester independence');
            }
            foreach ($request->decisionsForStage($key) as $decision) {
                if ($decision->principalId === $review->reviewerId || $decision->actorId === $review->reviewerId) {
                    throw new DomainException('Exception reviewer conflicts with stage voter');
                }
            }
            $reviewIds[$review->id] = true;
            $request->exceptionReviewsByStage[$key] = $review;
        }

        // Restore veto evidence against the pinned published designation.
        foreach ($snapshot->vetoReviews as $review) {
            $key = $review->stageKey;
            $allowed = $vetoReviewersByStage[$key] ?? [];
            if (! isset($snapshot->stageStates[$key]) ||
                ! in_array($review->reviewerId, $allowed, true) ||
                isset($request->vetoReviewIds[$review->id]) ||
                isset($request->vetoReviewsByStage[$key][$review->reviewerId]) ||
                ! in_array($snapshot->stageStates[$key], [StageState::ACTIVE, StageState::APPROVED, StageState::REJECTED, StageState::EXPIRED], true) ||
                $review->reviewedAt < $snapshot->activatedAt[$key] ||
                $review->reviewedAt > $snapshot->lastChangedAt ||
                (isset($snapshot->expiryAt[$key]) && $review->reviewedAt >= $snapshot->expiryAt[$key]) ||
                in_array($review->reviewerId, [$snapshot->identity->makerId, $snapshot->identity->requesterId], true)) {
                throw new DomainException('Invalid stored veto evidence');
            }
            foreach ($request->decisionsForStage($key) as $decision) {
                if ($decision->actorId === $review->reviewerId || $decision->principalId === $review->reviewerId) {
                    throw new DomainException('Stored veto reviewer conflicts with stage voter');
                }
            }
            $request->vetoReviewIds[$review->id] = true;
            $request->vetoReviewsByStage[$key][$review->reviewerId] = $review;
        }
        foreach ($vetoReviewersByStage as $key => $reviewers) {
            if ($snapshot->stageStates[$key] === StageState::APPROVED) {
                foreach ($reviewers as $reviewer) {
                    if (($request->vetoReviewsByStage[$key][$reviewer]->decision ?? null)
                        !== VetoReview::CLEARED) {
                        throw new DomainException('Approved veto stage has incomplete clearances');
                    }
                }
            }
            if (in_array($snapshot->stageStates[$key], [StageState::ACTIVE, StageState::APPROVED], true)) {
                foreach ($request->vetoReviewsByStage[$key] ?? [] as $review) {
                    if ($review->decision === VetoReview::VETOED) {
                        throw new DomainException('Vetoed stage may not remain active or approved');
                    }
                }
            }
        }

        // Approved human stages must contain actual
        // positive decisions.
        foreach ($snapshot->stageStates as $key => $state) {
            if (
                $state === StageState::APPROVED &&
                ($authorizationModesByStage[$key]
                    ?? AuthorizationMode::MANUAL)
                !== AuthorizationMode::RULE_BASED &&
                ! in_array(
                    Vote::APPROVE,
                    $request->votesForStage($key),
                    true
                )
            ) {
                throw new DomainException(
                    'Approved human stage has no positive recorded vote'
                );
            }
        }

        // A returned/deferred attempt is terminal for voting but preserves its active
        // stage state and historical signatures for the successor attempt.
        if (in_array($snapshot->status, [ApprovalRequestStatus::RETURNED, ApprovalRequestStatus::DEFERRED], true) &&
            (count($snapshot->stageStates) !== 1 || ! in_array(StageState::ACTIVE, $snapshot->stageStates, true))) {
            throw new DomainException('Invalid returned or deferred attempt');
        }

        // Validate overall request status.
        if (
            $snapshot->status ===
            ApprovalRequestStatus::IN_PROGRESS &&
            ! in_array(
                StageState::ACTIVE,
                $snapshot->stageStates,
                true
            )
        ) {
            throw new DomainException(
                'In-progress request has no active stage'
            );
        }

        if (
            $snapshot->status ===
            ApprovalRequestStatus::REJECTED &&
            ! in_array(
                StageState::REJECTED,
                $snapshot->stageStates,
                true
            )
        ) {
            throw new DomainException(
                'Rejected request has no rejected stage'
            );
        }

        if (
            $snapshot->status ===
            ApprovalRequestStatus::EXPIRED &&
            ! in_array(
                StageState::EXPIRED,
                $snapshot->stageStates,
                true
            )
        ) {
            throw new DomainException(
                'Expired request has no expired stage'
            );
        }

        if (
            $snapshot->status ===
            ApprovalRequestStatus::AUTHORIZED
        ) {
            foreach ($snapshot->stageStates as $state) {
                if (! in_array($state, [
                    StageState::APPROVED,
                    StageState::SKIPPED,
                ], true)) {
                    throw new DomainException(
                        'Authorized request contains unresolved or failed stage'
                    );
                }
            }

            $used = [];

            foreach (
                $graph->inDependencyOrder() as $stage
            ) {
                foreach ($stage->dependencies as $dependency) {
                    $used[$dependency->stageId] = true;
                }
            }

            foreach ($snapshot->stageStates as $key => $state) {
                if (
                    ! isset($used[$key]) &&
                    $state !== StageState::APPROVED
                ) {
                    throw new DomainException(
                        'Authorized request has unapproved terminal leaf'
                    );
                }
            }
        }

        // Restore committed state directly.
        $request->status = $snapshot->status;
        $request->states = $snapshot->stageStates;
        $request->activatedAt = $snapshot->activatedAt;
        $request->expiryAt = $snapshot->expiryAt;
        $request->revision = $snapshot->domainRevision;
        $request->lastChangedAt = $snapshot->lastChangedAt;

        // Critical: historical state must not produce new events.
        $request->uncommittedEvents = [];

        return $request;
    }
}
