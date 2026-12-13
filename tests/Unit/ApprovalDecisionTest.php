<?php

namespace Tetranyble\Approval\Tests\Unit;

use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Domain\Authorization\AuthorizationMode;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\Delegation\DelegationMode;
use Tetranyble\Approval\Domain\Request\ApprovalDecision;
use Tetranyble\Approval\Domain\Request\ApprovalDecisionRecorded;
use Tetranyble\Approval\Domain\Request\ApprovalRequest;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;
use Tetranyble\Approval\Domain\Routing\RoutingFacts;
use Tetranyble\Approval\Domain\Routing\StageDefinition;
use Tetranyble\Approval\Domain\Routing\WorkflowGraph;
use Tetranyble\Approval\Domain\Timeout\TimeoutActionType;
use Tetranyble\Approval\Domain\Timeout\TimeoutPolicy;
use Tetranyble\Approval\Domain\Timeout\TimeoutSchedule;

class ApprovalDecisionTest extends TestCase
{
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable(
            '2026-12-12T12:00:00+00:00'
        );
    }

    private function request(
        array $authorizationModes = [],
        array $timeoutPolicies = [],
    ): ApprovalRequest {
        return ApprovalRequest::submit(
            identity: new ApprovalRequestIdentity(
                'request-100',
                'workspace-1',
                'LOAN_APPROVAL',
                'version-1',
                'loan',
                'loan-123',
                'maker-1',
                'maker-1'
            ),
            graph: new WorkflowGraph([
                new StageDefinition('COMMITTEE'),
            ]),
            frozenRoutingFacts: new RoutingFacts([]),
            at: $this->now,
            timeoutPoliciesByStage: $timeoutPolicies,
            authorizationModesByStage: $authorizationModes,
        );
    }

    private function decision(
        string $id,
        string $principal,
        string $actor,
        Vote $vote = Vote::APPROVE,
        ?string $evidenceId = null,
        ?DelegationMode $mode = null,
        ?DateTimeImmutable $decidedAt = null,
    ): ApprovalDecision {
        return new ApprovalDecision(
            id: $id,
            stageKey: 'COMMITTEE',
            principalId: $principal,
            actorId: $actor,
            vote: $vote,
            decidedAt: $decidedAt ?? $this->now,
            delegationEvidenceId: $evidenceId,
            delegationMode: $mode,
        );
    }

    public function test_direct_vote_is_recorded_once(): void
    {
        $request = $this->request();

        $decision = $this->decision(
            'decision-1',
            'alice',
            'alice'
        );

        $before = $request->revision();

        self::assertTrue(
            $request->recordDecision($decision)
        );

        self::assertSame(
            ['alice' => Vote::APPROVE],
            $request->votesForStage('COMMITTEE')
        );

        self::assertFalse(
            $request->recordDecision($decision)
        );

        self::assertSame(
            $before + 1,
            $request->revision()
        );
    }

    public function test_delegation_preserves_actual_actor(): void
    {
        $request = $this->request();

        $decision = $this->decision(
            'decision-2',
            'alice',
            'carol',
            Vote::APPROVE,
            'grant-45',
            DelegationMode::EXPLICIT
        );

        $request->recordDecision($decision);

        self::assertSame(
            ['alice' => 'carol'],
            $request->recordedActorsForStage('COMMITTEE')
        );

        $events = array_values(array_filter(
            $request->uncommittedEvents(),
            fn ($event) => $event instanceof ApprovalDecisionRecorded
        ));

        self::assertCount(1, $events);
        self::assertSame('carol', $events[0]->actorId);
        self::assertSame('alice', $events[0]->principalId);
        self::assertSame(
            'grant-45',
            $events[0]->delegationEvidenceId
        );
    }

    public function test_same_slot_cannot_vote_twice(): void
    {
        $request = $this->request();

        $request->recordDecision(
            $this->decision('d1', 'alice', 'alice')
        );

        $this->expectException(DomainException::class);

        $request->recordDecision(
            $this->decision(
                'd2',
                'alice',
                'bob',
                Vote::APPROVE,
                'grant-2',
                DelegationMode::EXPLICIT
            )
        );
    }

    public function test_same_actor_cannot_vote_for_two_slots(): void
    {
        $request = $this->request();

        $request->recordDecision(
            $this->decision(
                'd1',
                'alice',
                'carol',
                Vote::APPROVE,
                'grant-1',
                DelegationMode::EXPLICIT
            )
        );

        $this->expectException(DomainException::class);

        $request->recordDecision(
            $this->decision(
                'd2',
                'bob',
                'carol',
                Vote::APPROVE,
                'grant-2',
                DelegationMode::EXPLICIT
            )
        );
    }

    public function test_conflicting_idempotency_key_is_rejected(): void
    {
        $request = $this->request();

        $request->recordDecision(
            $this->decision('d1', 'alice', 'alice')
        );

        $this->expectException(DomainException::class);

        $request->recordDecision(
            $this->decision(
                'd1',
                'alice',
                'alice',
                Vote::REJECT
            )
        );
    }

    public function test_delegation_evidence_is_required(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->decision(
            'd1',
            'alice',
            'carol'
        );
    }

    public function test_automated_stage_rejects_manual_votes(): void
    {
        $request = $this->request([
            'COMMITTEE' => AuthorizationMode::RULE_BASED,
        ]);

        $this->expectException(DomainException::class);

        $request->recordDecision(
            $this->decision('d1', 'alice', 'alice')
        );
    }

    public function test_expiration_blocks_late_vote(): void
    {
        $request = $this->request(
            timeoutPolicies: [
                'COMMITTEE' => TimeoutPolicy::schedule([
                    new TimeoutSchedule(
                        'expire',
                        TimeoutActionType::EXPIRE,
                        3600
                    ),
                ]),
            ]
        );

        $this->expectException(DomainException::class);

        $request->recordDecision(
            $this->decision(
                'd1',
                'alice',
                'alice',
                decidedAt: $this->now->modify('+1 hour')
            )
        );
    }

    public function test_cancelled_request_refuses_new_votes(): void
    {
        $request = $this->request();

        $request->cancel('WITHDRAWN', $this->now);

        $this->expectException(DomainException::class);

        $request->recordDecision(
            $this->decision('d1', 'alice', 'alice')
        );
    }
}
