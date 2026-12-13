<?php

namespace Tetranyble\Approval\Domain\Decision\Rules;

use Tetranyble\Approval\Domain\Decision\DecisionContext;
use Tetranyble\Approval\Domain\Decision\DecisionRule;
use Tetranyble\Approval\Domain\Decision\DecisionStatus;
use Tetranyble\Approval\Domain\Decision\ThresholdUnit;

class ThresholdRule implements DecisionRule
{
    public function __construct(
        private int $required,
        private ThresholdUnit $unit = ThresholdUnit::COUNT,
    ) {
        if (
            $required < 1 ||
            (
                $unit === ThresholdUnit::BASIS_POINTS &&
                $required > 10_000
            )
        ) {
            throw new \InvalidArgumentException(
                'Invalid approval threshold'
            );
        }
    }

    public function evaluate(
        DecisionContext $context
    ): DecisionStatus {
        $total = $context->eligibleCount();

        if ($total === 0) {
            return DecisionStatus::IMPOSSIBLE;
        }

        $needed = $this->unit === ThresholdUnit::COUNT
            ? $this->required
            : intdiv(
                $total * $this->required + 9_999,
                10_000
            );

        $approved = $context->approvedCount();
        $pending = $context->pendingCount();

        if ($approved >= $needed) {
            return DecisionStatus::SATISFIED;
        }

        if ($approved + $pending < $needed) {
            return DecisionStatus::IMPOSSIBLE;
        }

        return DecisionStatus::PENDING;
    }
}
