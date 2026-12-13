<?php

namespace Tetranyble\Approval\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Domain\Decision\CompositeOperator;
use Tetranyble\Approval\Domain\Decision\DecisionContext;
use Tetranyble\Approval\Domain\Decision\DecisionStatus;
use Tetranyble\Approval\Domain\Decision\Rules\AllRule;
use Tetranyble\Approval\Domain\Decision\Rules\AnyOneRule;
use Tetranyble\Approval\Domain\Decision\Rules\CompositeRule;
use Tetranyble\Approval\Domain\Decision\Rules\ThresholdRule;
use Tetranyble\Approval\Domain\Decision\Rules\WeightedRule;
use Tetranyble\Approval\Domain\Decision\ThresholdUnit;
use Tetranyble\Approval\Domain\Decision\Vote;

class DecisionRulesTest extends TestCase
{
    private function context(): DecisionContext
    {
        return new DecisionContext(
            eligibleWeights: [
                'user-1' => 3,
                'user-2' => 2,
                'user-3' => 1,
                'user-4' => 1,
                'user-5' => 1,
            ],
            votes: [
                'user-1' => Vote::APPROVE,
                'user-2' => Vote::APPROVE,
                'user-3' => Vote::REJECT,
            ],
        );
    }

    public function test_any_one_is_satisfied(): void
    {
        $this->assertSame(
            DecisionStatus::SATISFIED,
            (new AnyOneRule)->evaluate($this->context())
        );
    }

    public function test_all_becomes_impossible_after_rejection(): void
    {
        $this->assertSame(
            DecisionStatus::IMPOSSIBLE,
            (new AllRule)->evaluate($this->context())
        );
    }

    public function test_three_of_five_remains_pending(): void
    {
        $this->assertSame(
            DecisionStatus::PENDING,
            (new ThresholdRule(3))
                ->evaluate($this->context())
        );
    }

    public function test_percentage_rounds_up(): void
    {
        $rule = new ThresholdRule(
            7500,
            ThresholdUnit::BASIS_POINTS
        );

        $this->assertSame(
            DecisionStatus::PENDING,
            $rule->evaluate($this->context())
        );
    }

    public function test_weighted_approval_is_satisfied(): void
    {
        $this->assertSame(
            DecisionStatus::SATISFIED,
            (new WeightedRule(5))
                ->evaluate($this->context())
        );
    }

    public function test_composite_all_of(): void
    {
        $rule = new CompositeRule(
            CompositeOperator::ALL_OF,
            [
                new ThresholdRule(2),
                new WeightedRule(5),
            ]
        );

        $this->assertSame(
            DecisionStatus::SATISFIED,
            $rule->evaluate($this->context())
        );
    }

    public function test_composite_any_of(): void
    {
        $rule = new CompositeRule(
            CompositeOperator::ANY_OF,
            [
                new ThresholdRule(5),
                new WeightedRule(5),
            ]
        );

        $this->assertSame(
            DecisionStatus::SATISFIED,
            $rule->evaluate($this->context())
        );
    }

    public function test_ineligible_vote_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new DecisionContext(
            eligibleWeights: ['user-1' => 1],
            votes: ['user-2' => Vote::APPROVE],
        );
    }
}
