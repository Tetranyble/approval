<?php

namespace Tetranyble\Approval\Domain\Authorization\Rule;

use Tetranyble\Approval\Domain\Authorization\AutomatedEvaluation;
use Tetranyble\Approval\Domain\Authorization\AutomatedOutcome;
use Tetranyble\Approval\Domain\Authorization\AutomatedRule;
use Tetranyble\Approval\Domain\Authorization\AutomationFacts;

class LowRiskTransferRule implements AutomatedRule
{
    public function __construct(
        private int $maximumMinorUnits = 10_000_000
    ) {
        if ($maximumMinorUnits < 1) {
            throw new \InvalidArgumentException(
                'Amount limit must be positive'
            );
        }
    }

    public function key(): string
    {
        return 'LOW_RISK_TRANSFER';
    }

    public function version(): int
    {
        return 1;
    }

    public function evaluate(
        AutomationFacts $facts
    ): AutomatedEvaluation {
        $amount = $facts->integer('amountMinor');
        $currency = $facts->string('currency');
        $risk = $facts->string('riskLevel');
        $kyc = $facts->boolean('kycVerified');
        $fraud = $facts->boolean('fraudConfirmed');

        if ($amount <= 0) {
            return new AutomatedEvaluation(
                AutomatedOutcome::FAIL,
                'INVALID_AMOUNT'
            );
        }

        if ($fraud) {
            return new AutomatedEvaluation(
                AutomatedOutcome::FAIL,
                'CONFIRMED_FRAUD'
            );
        }

        if (
            $currency !== 'NGN' ||
            $amount > $this->maximumMinorUnits ||
            $risk !== 'LOW' ||
            ! $kyc
        ) {
            return new AutomatedEvaluation(
                AutomatedOutcome::REVIEW,
                'MANUAL_REVIEW_REQUIRED'
            );
        }

        return new AutomatedEvaluation(
            AutomatedOutcome::PASS,
            'LOW_RISK_RULE_PASSED'
        );
    }
}
