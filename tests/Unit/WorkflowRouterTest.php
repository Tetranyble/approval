<?php

namespace Tetranyble\Approval\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Domain\Routing\FlagCondition;
use Tetranyble\Approval\Domain\Routing\RoutingFacts;
use Tetranyble\Approval\Domain\Routing\RoutingSnapshot;
use Tetranyble\Approval\Domain\Routing\StageDefinition;
use Tetranyble\Approval\Domain\Routing\StageDependency;
use Tetranyble\Approval\Domain\Routing\StageState;
use Tetranyble\Approval\Domain\Routing\WorkflowGraph;
use Tetranyble\Approval\Domain\Routing\WorkflowRouter;

class WorkflowRouterTest extends TestCase
{
    private function plan(
        WorkflowGraph $graph,
        array $states,
        array $flags = [],
    ): array {
        $transitions = (new WorkflowRouter)->plan(
            $graph,
            new RoutingSnapshot($states),
            new RoutingFacts($flags)
        );

        return array_map(
            fn ($t) => [$t->stageId, $t->to],
            $transitions
        );
    }

    public function test_sequential_routing(): void
    {
        $graph = new WorkflowGraph([
            new StageDefinition('A'),
            new StageDefinition('B', [
                new StageDependency('A'),
            ]),
            new StageDefinition('C', [
                new StageDependency('B'),
            ]),
        ]);

        $result = $this->plan($graph, [
            'A' => StageState::APPROVED,
            'B' => StageState::WAITING,
            'C' => StageState::WAITING,
        ]);

        $this->assertSame([
            ['B', StageState::ACTIVE],
        ], $result);
    }

    public function test_parallel_routing(): void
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

        $result = $this->plan($graph, [
            'A' => StageState::APPROVED,
            'B' => StageState::WAITING,
            'C' => StageState::WAITING,
        ]);

        $this->assertSame([
            ['B', StageState::ACTIVE],
            ['C', StageState::ACTIVE],
        ], $result);
    }

    public function test_conditional_branch_and_join(): void
    {
        $graph = new WorkflowGraph([
            new StageDefinition('A'),

            new StageDefinition(
                'HIGH',
                [new StageDependency('A')],
                new FlagCondition('highRisk'),
            ),

            new StageDefinition(
                'LOW',
                [new StageDependency('A')],
                new FlagCondition('highRisk', false),
            ),

            new StageDefinition('FINAL', [
                new StageDependency('HIGH', true),
                new StageDependency('LOW', true),
            ]),
        ]);

        $result = $this->plan(
            $graph,
            [
                'A' => StageState::APPROVED,
                'HIGH' => StageState::WAITING,
                'LOW' => StageState::WAITING,
                'FINAL' => StageState::WAITING,
            ],
            ['highRisk' => true],
        );

        $this->assertSame([
            ['HIGH', StageState::ACTIVE],
            ['LOW', StageState::SKIPPED],
        ], $result);

        // The applicable review has completed.
        $result = $this->plan(
            $graph,
            [
                'A' => StageState::APPROVED,
                'HIGH' => StageState::APPROVED,
                'LOW' => StageState::SKIPPED,
                'FINAL' => StageState::WAITING,
            ],
            ['highRisk' => true],
        );

        $this->assertSame([
            ['FINAL', StageState::ACTIVE],
        ], $result);
    }

    public function test_rejected_dependency_blocks_stage(): void
    {
        $graph = new WorkflowGraph([
            new StageDefinition('A'),
            new StageDefinition('B', [
                new StageDependency('A'),
            ]),
        ]);

        $this->assertSame([
            ['B', StageState::BLOCKED],
        ], $this->plan($graph, [
            'A' => StageState::REJECTED,
            'B' => StageState::WAITING,
        ]));
    }

    public function test_all_skipped_branches_cannot_activate_join(): void
    {
        $graph = new WorkflowGraph([
            new StageDefinition('A'),
            new StageDefinition('B'),
            new StageDefinition('FINAL', [
                new StageDependency('A', true),
                new StageDependency('B', true),
            ]),
        ]);

        $this->assertSame([
            ['FINAL', StageState::SKIPPED],
        ], $this->plan($graph, [
            'A' => StageState::SKIPPED,
            'B' => StageState::SKIPPED,
            'FINAL' => StageState::WAITING,
        ]));
    }

    public function test_cycle_is_rejected(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        new WorkflowGraph([
            new StageDefinition('A', [
                new StageDependency('B'),
            ]),
            new StageDefinition('B', [
                new StageDependency('A'),
            ]),
        ]);
    }

    public function test_unknown_dependency_is_rejected(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        new WorkflowGraph([
            new StageDefinition('A', [
                new StageDependency('MISSING'),
            ]),
        ]);
    }

    public function test_missing_routing_fact_fails(): void
    {
        $graph = new WorkflowGraph([
            new StageDefinition(
                'A',
                condition: new FlagCondition('highRisk')
            ),
        ]);

        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->plan(
            $graph,
            ['A' => StageState::WAITING],
            []
        );
    }
}
