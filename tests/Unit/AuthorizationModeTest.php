<?php

namespace Tetranyble\Approval\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Domain\Authorization\AuthorizationContext;
use Tetranyble\Approval\Domain\Authorization\AuthorizationEvaluator;
use Tetranyble\Approval\Domain\Authorization\AuthorizationOutcome;
use Tetranyble\Approval\Domain\Authorization\AuthorizationPolicy;
use Tetranyble\Approval\Domain\Authorization\AutomatedOutcome;
use Tetranyble\Approval\Domain\Authorization\AutomationFacts;
use Tetranyble\Approval\Domain\Authorization\Rule\LowRiskTransferRule;
use Tetranyble\Approval\Domain\Decision\DecisionStatus;

class AuthorizationModeTest extends TestCase
{
    private AuthorizationEvaluator $evaluator;

    protected function setUp(): void
    {
        $this->evaluator = new AuthorizationEvaluator([
            new LowRiskTransferRule,
        ]);
    }

    private function context(
        ?DecisionStatus $human = null,
        bool $mandatoryHuman = false,
        array $overrides = [],
    ): AuthorizationContext {
        return new AuthorizationContext(
            stageInstanceId: 'stage-123',
            humanDecisionStatus: $human,
            mandatoryHumanApproval: $mandatoryHuman,
            facts: new AutomationFacts(array_replace([
                'amountMinor' => 5_000_000,
                'currency' => 'NGN',
                'riskLevel' => 'LOW',
                'kycVerified' => true,
                'fraudConfirmed' => false,
            ], $overrides))
        );
    }

    public function test_manual_waits_for_human(): void
    {
        $assessment = $this->evaluator->evaluate(
            AuthorizationPolicy::manual(),
            $this->context(DecisionStatus::PENDING)
        );

        self::assertSame(
            AuthorizationOutcome::PENDING,
            $assessment->outcome
        );
    }

    public function test_manual_succeeds_with_human_approval(): void
    {
        $assessment = $this->evaluator->evaluate(
            AuthorizationPolicy::manual(),
            $this->context(DecisionStatus::SATISFIED)
        );

        self::assertSame(
            AuthorizationOutcome::SATISFIED,
            $assessment->outcome
        );
    }

    public function test_rule_based_passes_under_permitted_governance(): void
    {
        $assessment = $this->evaluator->evaluate(
            AuthorizationPolicy::ruleBased(
                'LOW_RISK_TRANSFER',
                1
            ),
            $this->context()
        );

        self::assertSame(
            AuthorizationOutcome::SATISFIED,
            $assessment->outcome
        );

        self::assertSame(
            AutomatedOutcome::PASS,
            $assessment->automatedOutcome
        );

        self::assertSame(
            'LOW_RISK_TRANSFER',
            $assessment->ruleKey
        );

        self::assertSame(1, $assessment->ruleVersion);
    }

    public function test_rule_based_cannot_bypass_mandatory_human(): void
    {
        $assessment = $this->evaluator->evaluate(
            AuthorizationPolicy::ruleBased(
                'LOW_RISK_TRANSFER',
                1
            ),
            $this->context(mandatoryHuman: true)
        );

        self::assertSame(
            AuthorizationOutcome::POLICY_VIOLATION,
            $assessment->outcome
        );
    }

    public function test_rule_based_routes_high_risk_for_review(): void
    {
        $assessment = $this->evaluator->evaluate(
            AuthorizationPolicy::ruleBased(
                'LOW_RISK_TRANSFER',
                1
            ),
            $this->context(
                overrides: ['riskLevel' => 'HIGH']
            )
        );

        self::assertSame(
            AuthorizationOutcome::REVIEW_REQUIRED,
            $assessment->outcome
        );
    }

    public function test_automation_denies_confirmed_fraud(): void
    {
        $assessment = $this->evaluator->evaluate(
            AuthorizationPolicy::ruleBased(
                'LOW_RISK_TRANSFER',
                1
            ),
            $this->context(
                overrides: ['fraudConfirmed' => true]
            )
        );

        self::assertSame(
            AuthorizationOutcome::DENIED,
            $assessment->outcome
        );
    }

    public function test_hybrid_requires_both_satisfied(): void
    {
        $policy = AuthorizationPolicy::hybrid(
            'LOW_RISK_TRANSFER',
            1
        );

        self::assertSame(
            AuthorizationOutcome::PENDING,
            $this->evaluator->evaluate(
                $policy,
                $this->context(DecisionStatus::PENDING)
            )->outcome
        );

        self::assertSame(
            AuthorizationOutcome::SATISFIED,
            $this->evaluator->evaluate(
                $policy,
                $this->context(DecisionStatus::SATISFIED)
            )->outcome
        );
    }

    public function test_human_approval_cannot_override_automated_review(): void
    {
        $assessment = $this->evaluator->evaluate(
            AuthorizationPolicy::hybrid(
                'LOW_RISK_TRANSFER',
                1
            ),
            $this->context(
                DecisionStatus::SATISFIED,
                overrides: [
                    'amountMinor' => 15_000_000,
                ]
            )
        );

        self::assertSame(
            AuthorizationOutcome::REVIEW_REQUIRED,
            $assessment->outcome
        );
    }

    public function test_impossible_human_requirement_is_denied(): void
    {
        $assessment = $this->evaluator->evaluate(
            AuthorizationPolicy::hybrid(
                'LOW_RISK_TRANSFER',
                1
            ),
            $this->context(DecisionStatus::IMPOSSIBLE)
        );

        self::assertSame(
            AuthorizationOutcome::DENIED,
            $assessment->outcome
        );
    }

    public function test_unknown_rule_version_fails_closed(): void
    {
        $this->expectException(
            InvalidArgumentException::class
        );

        $this->evaluator->evaluate(
            AuthorizationPolicy::ruleBased(
                'LOW_RISK_TRANSFER',
                2
            ),
            $this->context()
        );
    }

    public function test_invalid_or_missing_fact_fails_closed(): void
    {
        $this->expectException(
            InvalidArgumentException::class
        );

        $this->evaluator->evaluate(
            AuthorizationPolicy::ruleBased(
                'LOW_RISK_TRANSFER',
                1
            ),
            new AuthorizationContext(
                'stage-123',
                null,
                false,
                new AutomationFacts([
                    'riskLevel' => 'LOW',
                ])
            )
        );
    }

    public function test_duplicate_rule_version_cannot_register(): void
    {
        $this->expectException(
            InvalidArgumentException::class
        );

        new AuthorizationEvaluator([
            new LowRiskTransferRule,
            new LowRiskTransferRule,
        ]);
    }
}
