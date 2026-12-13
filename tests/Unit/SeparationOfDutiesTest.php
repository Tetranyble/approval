<?php

namespace Tetranyble\Approval\Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Domain\Assignment\DirectorySnapshot;
use Tetranyble\Approval\Domain\Assignment\Person;
use Tetranyble\Approval\Domain\Assignment\ScopeMembership;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\SeparationOfDuties\Constraints\ConflictingRoles;
use Tetranyble\Approval\Domain\SeparationOfDuties\Constraints\CrossStageDistinctness;
use Tetranyble\Approval\Domain\SeparationOfDuties\Constraints\DistinctApprovers;
use Tetranyble\Approval\Domain\SeparationOfDuties\Constraints\MakerChecker;
use Tetranyble\Approval\Domain\SeparationOfDuties\Constraints\NoSelfApproval;
use Tetranyble\Approval\Domain\SeparationOfDuties\Constraints\RoleConflict;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyContext;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyEvaluator;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyStatus;
use Tetranyble\Approval\Domain\SeparationOfDuties\ProposedVote;
use Tetranyble\Approval\Domain\SeparationOfDuties\RecordedVote;

class SeparationOfDutiesTest extends TestCase
{
    private DateTimeImmutable $now;

    private DirectorySnapshot $directory;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable(
            '2026-12-12T10:00:00Z'
        );

        $this->directory = new DirectorySnapshot(
            'bank',
            [
                new Person('maker', 'bank', true),
                new Person('requester', 'bank', true),
                new Person('alice', 'bank', true),
                new Person('bob', 'bank', true),
                new Person('carol', 'bank', true),
                new Person('delegate', 'bank', true),
                new Person('inactive', 'bank', false),

                new Person(
                    'dual',
                    'bank',
                    true,
                    roles: [
                        new ScopeMembership(
                            'PREPARER',
                            'branch:ikeja'
                        ),
                        new ScopeMembership(
                            'APPROVER',
                            'branch:ikeja'
                        ),
                    ]
                ),

                new Person(
                    'scoped',
                    'bank',
                    true,
                    roles: [
                        new ScopeMembership(
                            'PREPARER',
                            'branch:ikeja'
                        ),
                        new ScopeMembership(
                            'APPROVER',
                            'branch:lekki'
                        ),
                    ]
                ),
            ]
        );
    }

    private function vote(
        string $stage,
        string $principal,
        string $actor,
        Vote $decision
    ): RecordedVote {
        return new RecordedVote(
            'wf-1',
            $stage,
            $principal,
            $actor,
            $decision,
            $this->now->modify('-1 hour')
        );
    }

    private function context(
        array $votes = []
    ): DutyContext {
        return new DutyContext(
            workflowInstanceId: 'wf-1',
            stageKey: 'COMMITTEE',
            scopeKey: 'branch:ikeja',
            requesterId: 'requester',
            makerId: 'maker',
            asOf: $this->now,
            directory: $this->directory,
            recordedVotes: $votes
        );
    }

    private function evaluator(): DutyEvaluator
    {
        return new DutyEvaluator([
            new NoSelfApproval,
            new DistinctApprovers(2),
            new CrossStageDistinctness(['BRANCH']),
            new ConflictingRoles([
                new RoleConflict(
                    'PREPARER',
                    'APPROVER'
                ),
            ]),
            new MakerChecker,
        ]);
    }

    public function test_independent_actor_is_permitted(): void
    {
        self::assertTrue(
            $this->evaluator()->assessVote(
                $this->context(),
                new ProposedVote('alice', 'alice')
            )->permitted
        );
    }

    public function test_requester_cannot_approve_through_proxy(): void
    {
        $assessment = $this->evaluator()->assessVote(
            $this->context(),
            new ProposedVote('requester', 'carol')
        );

        self::assertContains(
            'SELF_APPROVAL_FORBIDDEN',
            $assessment->reasonCodes
        );
    }

    public function test_maker_cannot_check_through_proxy(): void
    {
        $assessment = $this->evaluator()->assessVote(
            $this->context(),
            new ProposedVote('maker', 'carol')
        );

        self::assertContains(
            'MAKER_CANNOT_CHECK',
            $assessment->reasonCodes
        );
    }

    public function test_distinct_approvers_are_required(): void
    {
        $one = $this->context([
            $this->vote(
                'COMMITTEE',
                'alice',
                'alice',
                Vote::APPROVE
            ),
        ]);

        self::assertSame(
            DutyStatus::PENDING,
            $this->evaluator()
                ->assessCompletion($one)->status
        );

        $two = $this->context([
            $this->vote(
                'COMMITTEE',
                'alice',
                'delegate',
                Vote::APPROVE
            ),
            $this->vote(
                'COMMITTEE',
                'bob',
                'bob',
                Vote::APPROVE
            ),
        ]);

        self::assertSame(
            DutyStatus::SATISFIED,
            $this->evaluator()
                ->assessCompletion($two)->status
        );
    }

    public function test_repeated_actor_is_denied(): void
    {
        $context = $this->context([
            $this->vote(
                'COMMITTEE',
                'alice',
                'alice',
                Vote::APPROVE
            ),
        ]);

        $assessment = $this->evaluator()->assessVote(
            $context,
            new ProposedVote('bob', 'alice')
        );

        self::assertContains(
            'ACTOR_ALREADY_VOTED',
            $assessment->reasonCodes
        );
    }

    public function test_cross_stage_reuse_is_denied(): void
    {
        $context = $this->context([
            $this->vote(
                'BRANCH',
                'alice',
                'delegate',
                Vote::APPROVE
            ),
        ]);

        $assessment = $this->evaluator()->assessVote(
            $context,
            new ProposedVote('carol', 'delegate')
        );

        self::assertContains(
            'CROSS_STAGE_ACTOR_REUSE',
            $assessment->reasonCodes
        );
    }

    public function test_conflicting_roles_respect_scope(): void
    {
        self::assertFalse(
            $this->evaluator()->assessVote(
                $this->context(),
                new ProposedVote('dual', 'dual')
            )->permitted
        );

        self::assertTrue(
            $this->evaluator()->assessVote(
                $this->context(),
                new ProposedVote('scoped', 'scoped')
            )->permitted
        );
    }

    public function test_historical_violation_blocks_completion(): void
    {
        $context = $this->context([
            $this->vote(
                'COMMITTEE',
                'maker',
                'alice',
                Vote::APPROVE
            ),
        ]);

        self::assertSame(
            DutyStatus::VIOLATED,
            $this->evaluator()
                ->assessCompletion($context)->status
        );
    }

    public function test_inactive_actor_is_denied(): void
    {
        $assessment = $this->evaluator()->assessVote(
            $this->context(),
            new ProposedVote('alice', 'inactive')
        );

        self::assertFalse($assessment->permitted);
    }

    public function test_cross_workflow_votes_fail_closed(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->context([
            new RecordedVote(
                'another-workflow',
                'BRANCH',
                'alice',
                'alice',
                Vote::APPROVE,
                $this->now
            ),
        ]);
    }

    public function test_duplicate_recorded_actor_fails_closed(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->context([
            $this->vote(
                'COMMITTEE',
                'alice',
                'carol',
                Vote::APPROVE
            ),
            $this->vote(
                'COMMITTEE',
                'bob',
                'carol',
                Vote::APPROVE
            ),
        ]);
    }
}
