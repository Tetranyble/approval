<?php

namespace Tetranyble\Approval\Domain\Authorization;

use Tetranyble\Approval\Domain\Decision\DecisionStatus;

class AuthorizationEvaluator
{
    /** @var array<string, AutomatedRule> */
    private array $registeredRules;

    /** @param list<AutomatedRule> $rules */
    public function __construct(array $rules = [])
    {
        $registered = [];

        foreach ($rules as $rule) {
            if (
                ! $rule instanceof AutomatedRule ||
                ! preg_match(
                    '/^[A-Z][A-Z0-9_]{0,79}$/D',
                    $rule->key()
                ) ||
                $rule->version() < 1
            ) {
                throw new \InvalidArgumentException(
                    'Invalid automated rule'
                );
            }

            $identifier = self::identifier(
                $rule->key(),
                $rule->version()
            );

            if (isset($registered[$identifier])) {
                throw new \InvalidArgumentException(
                    'Duplicate automated rule'
                );
            }

            $registered[$identifier] = $rule;
        }

        $this->registeredRules = $registered;
    }

    /** Return the actual version-pinned automated rule result, independently of human quorum status. */
    public function evaluateAutomated(AuthorizationPolicy $policy, AutomationFacts $facts): AutomatedEvaluation
    {
        if ($policy->mode === AuthorizationMode::MANUAL || $policy->ruleKey === null || $policy->ruleVersion === null) {
            throw new \InvalidArgumentException('No automated rule configured for stage');
        }
        $identifier = self::identifier($policy->ruleKey, $policy->ruleVersion);
        $rule = $this->registeredRules[$identifier]
            ?? throw new \InvalidArgumentException('Unknown or unpublished automated rule version');

        return $rule->evaluate($facts);
    }

    public function evaluate(
        AuthorizationPolicy $policy,
        AuthorizationContext $context
    ): AuthorizationAssessment {

        // No automatic-only authorization when
        // human approval is mandatory.
        if (
            $policy->mode === AuthorizationMode::RULE_BASED &&
            $context->mandatoryHumanApproval
        ) {
            return new AuthorizationAssessment(
                AuthorizationOutcome::POLICY_VIOLATION,
                'MANDATORY_HUMAN_APPROVAL'
            );
        }

        // RULE_BASED must not contain unexpected
        // human approval data.
        if (
            $policy->mode === AuthorizationMode::RULE_BASED &&
            $context->humanDecisionStatus !== null
        ) {
            return new AuthorizationAssessment(
                AuthorizationOutcome::POLICY_VIOLATION,
                'UNEXPECTED_HUMAN_DECISION'
            );
        }

        // MANUAL and HYBRID require a human
        // evaluation result.
        if (
            $policy->mode !== AuthorizationMode::RULE_BASED &&
            $context->humanDecisionStatus === null
        ) {
            return new AuthorizationAssessment(
                AuthorizationOutcome::POLICY_VIOLATION,
                'HUMAN_DECISION_MISSING'
            );
        }

        // An impossible human requirement cannot
        // be overridden by automation.
        if (
            $policy->mode !== AuthorizationMode::RULE_BASED &&
            $context->humanDecisionStatus
            === DecisionStatus::IMPOSSIBLE
        ) {
            return new AuthorizationAssessment(
                AuthorizationOutcome::DENIED,
                'HUMAN_APPROVAL_IMPOSSIBLE'
            );
        }

        // MANUAL has no automated rule.
        if ($policy->mode === AuthorizationMode::MANUAL) {
            $satisfied = $context->humanDecisionStatus
                === DecisionStatus::SATISFIED;

            return new AuthorizationAssessment(
                $satisfied
                    ? AuthorizationOutcome::SATISFIED
                    : AuthorizationOutcome::PENDING,
                $satisfied
                    ? 'HUMAN_APPROVAL_SATISFIED'
                    : 'HUMAN_APPROVAL_PENDING'
            );
        }

        if (
            $policy->ruleKey === null ||
            $policy->ruleVersion === null
        ) {
            throw new \InvalidArgumentException(
                'Missing automated rule reference'
            );
        }

        // Resolve exactly the configured rule version.
        $identifier = self::identifier(
            $policy->ruleKey,
            $policy->ruleVersion
        );

        $rule = $this->registeredRules[$identifier]
            ?? throw new \InvalidArgumentException(
                'Unknown or unpublished automated rule version'
            );

        $automatic = $rule->evaluate($context->facts);

        if ($automatic->outcome === AutomatedOutcome::FAIL) {
            return $this->assessment(
                AuthorizationOutcome::DENIED,
                'AUTOMATED_RULE_FAILED',
                $automatic,
                $policy
            );
        }

        if ($automatic->outcome === AutomatedOutcome::REVIEW) {
            return $this->assessment(
                AuthorizationOutcome::REVIEW_REQUIRED,
                'AUTOMATED_REVIEW_REQUIRED',
                $automatic,
                $policy
            );
        }

        // HYBRID requires BOTH automation and
        // human decision requirements to succeed.
        if (
            $policy->mode === AuthorizationMode::HYBRID &&
            $context->humanDecisionStatus
            !== DecisionStatus::SATISFIED
        ) {
            return $this->assessment(
                AuthorizationOutcome::PENDING,
                'HUMAN_APPROVAL_PENDING',
                $automatic,
                $policy
            );
        }

        return $this->assessment(
            AuthorizationOutcome::SATISFIED,
            $policy->mode === AuthorizationMode::HYBRID
                ? 'HYBRID_REQUIREMENTS_SATISFIED'
                : 'AUTOMATED_REQUIREMENT_SATISFIED',
            $automatic,
            $policy
        );
    }

    private static function identifier(
        string $key,
        int $version
    ): string {
        return "{$key}@{$version}";
    }

    private function assessment(
        AuthorizationOutcome $outcome,
        string $reason,
        AutomatedEvaluation $evaluation,
        AuthorizationPolicy $policy
    ): AuthorizationAssessment {
        return new AuthorizationAssessment(
            outcome: $outcome,
            reasonCode: $reason,
            ruleKey: $policy->ruleKey,
            ruleVersion: $policy->ruleVersion,
            automatedOutcome: $evaluation->outcome,
            automationReasonCode: $evaluation->reasonCode,
        );
    }
}
