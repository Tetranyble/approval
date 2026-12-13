<?php

namespace Tetranyble\Approval\Domain\Rejection;

use Tetranyble\Approval\Domain\Decision\DecisionStatus;
use Tetranyble\Approval\Domain\Rejection\Policies\AnyRejectPolicy;
use Tetranyble\Approval\Domain\Rejection\Policies\QuorumImpossiblePolicy;
use Tetranyble\Approval\Domain\Rejection\Policies\VetoPolicy;

class RejectionEngine
{
    /** @var array<string, CustomRejectionPolicy> */
    private array $customPolicies;

    /** @param list<CustomRejectionPolicy> $customPolicies */
    public function __construct(array $customPolicies = [])
    {
        $byKey = [];

        foreach ($customPolicies as $policy) {
            if (
                ! $policy instanceof CustomRejectionPolicy ||
                trim($policy->key()) === '' ||
                isset($byKey[$policy->key()])
            ) {
                throw new \InvalidArgumentException(
                    'Invalid or duplicate custom rejection policy'
                );
            }

            $byKey[$policy->key()] = $policy;
        }

        $this->customPolicies = $byKey;
    }

    /**
     * @param  non-empty-list<RejectionPolicyConfig>  $policies
     */
    public function evaluate(
        array $policies,
        RejectionContext $context
    ): RejectionResult {
        if ($policies === [] || ! array_is_list($policies)) {
            throw new \InvalidArgumentException(
                'At least one rejection policy required'
            );
        }

        $rejectReasons = [];
        $holdReasons = [];

        foreach ($policies as $config) {
            if (! $config instanceof RejectionPolicyConfig) {
                throw new \InvalidArgumentException(
                    'Invalid rejection policy config'
                );
            }

            $assessment = $this
                ->resolve($config)
                ->evaluate($context);

            switch ($assessment->disposition) {
                case RejectionDisposition::REJECT:
                    array_push(
                        $rejectReasons,
                        ...$assessment->reasonCodes
                    );
                    break;

                case RejectionDisposition::HOLD:
                    array_push(
                        $holdReasons,
                        ...$assessment->reasonCodes
                    );
                    break;

                case RejectionDisposition::NO_BLOCK:
                    break;
            }
        }

        // Non-negotiable invariant:
        // impossible positive approval requirements
        // cannot be authorized or held indefinitely.
        if (
            $context->decisionStatus === DecisionStatus::IMPOSSIBLE &&
            ! in_array(
                'APPROVAL_REQUIREMENT_UNREACHABLE',
                $rejectReasons,
                true
            )
        ) {
            $rejectReasons[] =
                'APPROVAL_REQUIREMENT_UNREACHABLE';
        }

        // REJECT takes precedence over HOLD.
        if ($rejectReasons !== []) {
            return RejectionResult::combined(
                RejectionDisposition::REJECT,
                array_values(array_unique($rejectReasons))
            );
        }

        // HOLD prevents final authorization.
        if ($holdReasons !== []) {
            return RejectionResult::combined(
                RejectionDisposition::HOLD,
                array_values(array_unique($holdReasons))
            );
        }

        return RejectionResult::noBlock();
    }

    private function resolve(
        RejectionPolicyConfig $config
    ): RejectionPolicy {
        return match ($config->type) {
            RejectionPolicyType::ANY_REJECT => new AnyRejectPolicy,

            RejectionPolicyType::QUORUM_IMPOSSIBLE => new QuorumImpossiblePolicy,

            RejectionPolicyType::VETO => new VetoPolicy(
                $config->vetoReviewerIds
            ),

            RejectionPolicyType::CUSTOM => $this->customPolicies[$config->customKey]
                ?? throw new \InvalidArgumentException(
                    'Unregistered custom rejection policy'
                ),
        };
    }
}
