<?php

namespace Tetranyble\Approval\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Domain\Coordination\CoordinationContext;
use Tetranyble\Approval\Domain\Coordination\CoordinationMode;
use Tetranyble\Approval\Domain\Coordination\CoordinationPlanner;
use Tetranyble\Approval\Domain\Coordination\ParallelCoordinator;
use Tetranyble\Approval\Domain\Coordination\SequentialCoordinator;
use Tetranyble\Approval\Domain\Decision\Vote;

class ApproverCoordinationTest extends TestCase
{
    private function planner(): CoordinationPlanner
    {
        return new CoordinationPlanner([
            CoordinationMode::SEQUENTIAL->value => new SequentialCoordinator,

            CoordinationMode::PARALLEL->value => new ParallelCoordinator,
        ]);
    }

    private function context(
        array $votes = [],
        bool $active = true
    ): CoordinationContext {
        return new CoordinationContext(
            stageIsActive: $active,
            orderedApproverIds: [
                'A', 'B', 'C', 'D', 'E',
            ],
            votes: $votes,
        );
    }

    public function test_sequential_starts_with_first_approver(): void
    {
        $plan = $this->planner()->plan(
            CoordinationMode::SEQUENTIAL,
            $this->context()
        );

        $this->assertSame(
            ['A'],
            $plan->actionableApproverIds
        );

        $this->assertSame(
            ['B', 'C', 'D', 'E'],
            $plan->queuedApproverIds
        );
    }

    public function test_sequential_advances_after_approval(): void
    {
        $plan = $this->planner()->plan(
            CoordinationMode::SEQUENTIAL,
            $this->context([
                'A' => Vote::APPROVE,
            ])
        );

        $this->assertSame(
            ['B'],
            $plan->actionableApproverIds
        );
    }

    public function test_sequential_advances_after_rejection_when_active(): void
    {
        $plan = $this->planner()->plan(
            CoordinationMode::SEQUENTIAL,
            $this->context([
                'A' => Vote::REJECT,
            ])
        );

        $this->assertSame(
            ['B'],
            $plan->actionableApproverIds
        );
    }

    public function test_sequential_advances_after_abstention(): void
    {
        $plan = $this->planner()->plan(
            CoordinationMode::SEQUENTIAL,
            $this->context([
                'A' => Vote::ABSTAIN,
            ])
        );

        $this->assertSame(
            ['B'],
            $plan->actionableApproverIds
        );
    }

    public function test_parallel_activates_all_pending_approvers(): void
    {
        $plan = $this->planner()->plan(
            CoordinationMode::PARALLEL,
            $this->context()
        );

        $this->assertSame(
            ['A', 'B', 'C', 'D', 'E'],
            $plan->actionableApproverIds
        );

        $this->assertSame(
            [],
            $plan->queuedApproverIds
        );
    }

    public function test_parallel_excludes_existing_voters(): void
    {
        $plan = $this->planner()->plan(
            CoordinationMode::PARALLEL,
            $this->context([
                'A' => Vote::APPROVE,
                'B' => Vote::REJECT,
            ])
        );

        $this->assertSame(
            ['C', 'D', 'E'],
            $plan->actionableApproverIds
        );

        $this->assertSame(
            ['A', 'B'],
            $plan->decidedApproverIds
        );
    }

    public function test_inactive_stage_has_no_actionable_approvers(): void
    {
        foreach (CoordinationMode::cases() as $mode) {
            $plan = $this->planner()->plan(
                $mode,
                $this->context([], false)
            );

            $this->assertSame(
                [],
                $plan->actionableApproverIds
            );
        }
    }

    public function test_same_actor_cannot_act_twice(): void
    {
        $plan = $this->planner()->plan(
            CoordinationMode::PARALLEL,
            $this->context([
                'A' => Vote::APPROVE,
            ])
        );

        $this->assertFalse($plan->canAct('A'));
        $this->assertTrue($plan->canAct('B'));
    }

    public function test_duplicate_approvers_are_rejected(): void
    {
        $this->expectException(
            InvalidArgumentException::class
        );

        new CoordinationContext(
            true,
            ['A', 'B', 'A'],
            []
        );
    }

    public function test_unknown_voter_is_rejected(): void
    {
        $this->expectException(
            InvalidArgumentException::class
        );

        new CoordinationContext(
            true,
            ['A', 'B'],
            ['UNKNOWN' => Vote::APPROVE]
        );
    }

    public function test_empty_approver_list_is_rejected(): void
    {
        $this->expectException(
            InvalidArgumentException::class
        );

        new CoordinationContext(true, [], []);
    }

    public function test_no_more_actions_after_everyone_voted(): void
    {
        $plan = $this->planner()->plan(
            CoordinationMode::SEQUENTIAL,
            $this->context([
                'A' => Vote::APPROVE,
                'B' => Vote::APPROVE,
                'C' => Vote::APPROVE,
                'D' => Vote::REJECT,
                'E' => Vote::ABSTAIN,
            ])
        );

        $this->assertSame(
            [],
            $plan->actionableApproverIds
        );
    }
}
