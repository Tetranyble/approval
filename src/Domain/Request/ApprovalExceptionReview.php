<?php

namespace Tetranyble\Approval\Domain\Request;

use DateTimeImmutable;
use InvalidArgumentException;
use Tetranyble\Approval\Domain\Authorization\ExceptionReviewDecision;

/** One immutable, independently authorized decision for a rule's REVIEW outcome. */
readonly class ApprovalExceptionReview
{
    public function __construct(
        public string $id,
        public string $stageKey,
        public string $handlerKey,
        public string $ruleKey,
        public int $ruleVersion,
        public string $automationReason,
        public string $factsHash,
        public string $reviewerId,
        public ExceptionReviewDecision $decision,
        public DateTimeImmutable $reviewedAt,
        public string $reasonCode,
    ) {
        foreach ([$id, $stageKey, $handlerKey, $ruleKey, $automationReason, $reviewerId, $reasonCode] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Exception review identifiers and reason are required');
            }
        }
        if ($ruleVersion < 1 || ! preg_match('/^[0-9a-f]{64}$/D', $factsHash)) {
            throw new InvalidArgumentException('Invalid exception review rule version or facts hash');
        }
        if (! preg_match('/^[A-Z][A-Z0-9_]{0,79}$/D', $reasonCode)) {
            throw new InvalidArgumentException('Invalid exception review decision reason');
        }
    }

    public function sameCommandAs(self $other): bool
    {
        return $this->id === $other->id && $this->stageKey === $other->stageKey
            && $this->handlerKey === $other->handlerKey && $this->ruleKey === $other->ruleKey
            && $this->ruleVersion === $other->ruleVersion && $this->automationReason === $other->automationReason
            && $this->factsHash === $other->factsHash && $this->reviewerId === $other->reviewerId
            && $this->decision === $other->decision && $this->reasonCode === $other->reasonCode;
    }
}
