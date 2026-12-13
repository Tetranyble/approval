<?php

namespace Tetranyble\Approval\Domain\Decision\Rules;

use Tetranyble\Approval\Domain\Decision\CompositeOperator;
use Tetranyble\Approval\Domain\Decision\DecisionContext;
use Tetranyble\Approval\Domain\Decision\DecisionRule;
use Tetranyble\Approval\Domain\Decision\DecisionStatus;

class CompositeRule implements DecisionRule
{
    /**
     * @param  non-empty-list<DecisionRule>  $children
     */
    public function __construct(
        private CompositeOperator $operator,
        private array $children,
    ) {
        if ($children === []) {
            throw new \InvalidArgumentException(
                'Composite requires at least one rule'
            );
        }

        foreach ($children as $child) {
            if (! $child instanceof DecisionRule) {
                throw new \InvalidArgumentException(
                    'Invalid composite child'
                );
            }
        }
    }

    public function evaluate(
        DecisionContext $context
    ): DecisionStatus {
        $statuses = array_map(
            fn (DecisionRule $rule) => $rule->evaluate($context),
            $this->children
        );

        if ($this->operator === CompositeOperator::ALL_OF) {
            if (in_array(
                DecisionStatus::IMPOSSIBLE,
                $statuses,
                true
            )) {
                return DecisionStatus::IMPOSSIBLE;
            }

            return in_array(
                DecisionStatus::PENDING,
                $statuses,
                true
            )
                ? DecisionStatus::PENDING
                : DecisionStatus::SATISFIED;
        }

        if (in_array(
            DecisionStatus::SATISFIED,
            $statuses,
            true
        )) {
            return DecisionStatus::SATISFIED;
        }

        return in_array(
            DecisionStatus::PENDING,
            $statuses,
            true
        )
            ? DecisionStatus::PENDING
            : DecisionStatus::IMPOSSIBLE;
    }
}
