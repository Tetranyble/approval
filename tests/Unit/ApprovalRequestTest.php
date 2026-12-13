<?php

namespace Tetranyble\Approval\Tests\Unit;

use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Domain\Authorization\AuthorizationMode;
use Tetranyble\Approval\Domain\Authorization\AuthorizationOutcome;
use Tetranyble\Approval\Domain\Decision\DecisionStatus;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\Rejection\RejectionDisposition;
use Tetranyble\Approval\Domain\Request\ApprovalDecision;
use Tetranyble\Approval\Domain\Request\ApprovalRequest;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;
use Tetranyble\Approval\Domain\Request\StageEvaluation;
use Tetranyble\Approval\Domain\Routing\FlagCondition;
use Tetranyble\Approval\Domain\Routing\RoutingFacts;
use Tetranyble\Approval\Domain\Routing\StageDefinition;
use Tetranyble\Approval\Domain\Routing\StageDependency;
use Tetranyble\Approval\Domain\Routing\StageState;
use Tetranyble\Approval\Domain\Routing\WorkflowGraph;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyStatus;
use Tetranyble\Approval\Domain\Timeout\TimeoutActionType;
use Tetranyble\Approval\Domain\Timeout\TimeoutPolicy;
use Tetranyble\Approval\Domain\Timeout\TimeoutSchedule;

class ApprovalRequestTest extends TestCase
{
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable(
            '2026-12-12T12:00:00+00:00'
        );
    }

    private function identity(string $id): ApprovalRequestIdentity
    {
        return new ApprovalRequestIdentity(
            $id,
            'workspace-1',
            'LOAN_APPROVAL',
            'version-3',
            'loan',
            'loan-42',
            'requester-1',
            'maker-1'
        );
    }

    private function graph(): WorkflowGraph
    {
        return new WorkflowGraph([
            new StageDefinition('MANAGER'),
            new StageDefinition('CREDIT', [
                new StageDependency('MANAGER'),
            ]),
        ]);
    }

    private function satisfied(): StageEvaluation
    {
        return new StageEvaluation(
            AuthorizationMode::MANUAL,
            DecisionStatus::SATISFIED,
            RejectionDisposition::NO_BLOCK,
            AuthorizationOutcome::SATISFIED,
            DutyStatus::SATISFIED
        );
    }

    private function open(): ApprovalRequest
    {
        return ApprovalRequest::submit(
            $this->identity('request-1'),
            $this->graph(),
            new RoutingFacts([]),
            $this->now
        );
    }

    private function recordApproval(
        ApprovalRequest $request,
        string $stageKey,
        string $decisionId,
    ): void {
        $request->recordDecision(new ApprovalDecision(
            $decisionId,
            $stageKey,
            'approver-'.strtolower($stageKey),
            'approver-'.strtolower($stageKey),
            Vote::APPROVE,
            $this->now,
        ));
    }

    public function test_submission_activates_initial_stage(): void
    {
        $request = $this->open();

        self::assertSame(
            ApprovalRequestStatus::IN_PROGRESS,
            $request->status()
        );

        self::assertSame(
            StageState::ACTIVE,
            $request->stageState('MANAGER')
        );

        self::assertSame(
            StageState::WAITING,
            $request->stageState('CREDIT')
        );
    }

    public function test_approval_advances_and_completes(): void
    {
        $request = $this->open();

        $this->recordApproval($request, 'MANAGER', 'manager-1');

        $request->evaluateStage(
            'MANAGER',
            $this->satisfied(),
            $this->now
        );

        self::assertSame(
            StageState::ACTIVE,
            $request->stageState('CREDIT')
        );

        $this->recordApproval($request, 'CREDIT', 'credit-1');

        $request->evaluateStage(
            'CREDIT',
            $this->satisfied(),
            $this->now
        );

        self::assertSame(
            ApprovalRequestStatus::AUTHORIZED,
            $request->status()
        );
    }

    public function test_parallel_leaves_require_both_approvals(): void
    {
        $graph = new WorkflowGraph([
            new StageDefinition('A'),
            new StageDefinition('B', [
                new StageDependency('A'),
            ]),
            new StageDefinition('C', [
                new StageDependency('A'),
            ]),
        ]);

        $request = ApprovalRequest::submit(
            $this->identity('parallel'),
            $graph,
            new RoutingFacts([]),
            $this->now
        );

        $this->recordApproval($request, 'A', 'a-1');
        $request->evaluateStage('A', $this->satisfied(), $this->now);

        $this->recordApproval($request, 'B', 'b-1');
        $request->evaluateStage('B', $this->satisfied(), $this->now);

        self::assertSame(
            ApprovalRequestStatus::IN_PROGRESS,
            $request->status()
        );

        $this->recordApproval($request, 'C', 'c-1');
        $request->evaluateStage('C', $this->satisfied(), $this->now);

        self::assertSame(
            ApprovalRequestStatus::AUTHORIZED,
            $request->status()
        );
    }

    public function test_skipped_terminal_cannot_authorize(): void
    {
        $graph = new WorkflowGraph([
            new StageDefinition('A'),
            new StageDefinition(
                'B',
                [new StageDependency('A')],
                new FlagCondition('performB')
            ),
        ]);

        $request = ApprovalRequest::submit(
            $this->identity('conditional'),
            $graph,
            new RoutingFacts(['performB' => false]),
            $this->now
        );

        $previousRevision = $request->revision();

        try {
            $request->evaluateStage(
                'A',
                $this->satisfied(),
                $this->now
            );

            self::fail('Expected invalid completion path');
        } catch (DomainException) {
            self::assertSame(
                StageState::ACTIVE,
                $request->stageState('A')
            );

            self::assertSame(
                $previousRevision,
                $request->revision()
            );
        }
    }

    public function test_veto_hold_keeps_stage_active(): void
    {
        $request = $this->open();

        $evaluation = new StageEvaluation(
            AuthorizationMode::MANUAL,
            DecisionStatus::SATISFIED,
            RejectionDisposition::HOLD,
            AuthorizationOutcome::SATISFIED,
            DutyStatus::SATISFIED
        );

        self::assertFalse(
            $request->evaluateStage(
                'MANAGER',
                $evaluation,
                $this->now
            )
        );

        self::assertSame(
            StageState::ACTIVE,
            $request->stageState('MANAGER')
        );
    }

    public function test_terminal_rejection_closes_request(): void
    {
        $request = $this->open();

        $evaluation = new StageEvaluation(
            AuthorizationMode::MANUAL,
            DecisionStatus::PENDING,
            RejectionDisposition::REJECT,
            AuthorizationOutcome::PENDING,
            DutyStatus::SATISFIED
        );

        $request->evaluateStage(
            'MANAGER',
            $evaluation,
            $this->now
        );

        self::assertSame(
            ApprovalRequestStatus::REJECTED,
            $request->status()
        );

        self::assertSame(
            StageState::REJECTED,
            $request->stageState('MANAGER')
        );
    }

    public function test_manual_stage_cannot_switch_to_automation(): void
    {
        $request = $this->open();

        $evaluation = new StageEvaluation(
            AuthorizationMode::RULE_BASED,
            null,
            RejectionDisposition::NO_BLOCK,
            AuthorizationOutcome::SATISFIED,
            DutyStatus::SATISFIED
        );

        $this->expectException(DomainException::class);

        $request->evaluateStage(
            'MANAGER',
            $evaluation,
            $this->now
        );
    }

    public function test_late_approval_is_blocked_by_expiry(): void
    {
        $policy = TimeoutPolicy::schedule([
            new TimeoutSchedule(
                'deadline',
                TimeoutActionType::EXPIRE,
                72 * 3600
            ),
        ]);

        $request = ApprovalRequest::submit(
            $this->identity('deadline'),
            $this->graph(),
            new RoutingFacts([]),
            $this->now,
            timeoutPoliciesByStage: [
                'MANAGER' => $policy,
            ]
        );

        try {
            $request->evaluateStage(
                'MANAGER',
                $this->satisfied(),
                $this->now->modify('+73 hours')
            );

            self::fail('Late approval must be rejected');
        } catch (DomainException) {
            self::assertSame(
                StageState::ACTIVE,
                $request->stageState('MANAGER')
            );
        }

        $request->expireStage(
            'MANAGER',
            $this->now->modify('+73 hours')
        );

        self::assertSame(
            ApprovalRequestStatus::EXPIRED,
            $request->status()
        );
    }

    public function test_cancellation_is_terminal(): void
    {
        $request = $this->open();

        $request->cancel(
            'REQUESTER_WITHDRAWN',
            $this->now
        );

        self::assertSame(
            ApprovalRequestStatus::CANCELLED,
            $request->status()
        );

        $this->expectException(DomainException::class);

        $request->evaluateStage(
            'MANAGER',
            $this->satisfied(),
            $this->now
        );
    }
}
