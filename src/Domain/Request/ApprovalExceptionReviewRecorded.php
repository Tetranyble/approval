<?php

namespace Tetranyble\Approval\Domain\Request;

use DateTimeImmutable;
use Tetranyble\Approval\Domain\Authorization\ExceptionReviewDecision;

readonly class ApprovalExceptionReviewRecorded implements ApprovalEvent
{
    public string $type;

    public function __construct(
        public string $requestId,
        public string $reviewId,
        public string $stageKey,
        public string $reviewerId,
        public string $handlerKey,
        public string $ruleKey,
        public int $ruleVersion,
        public string $automationReason,
        public string $factsHash,
        public ExceptionReviewDecision $decision,
        public string $reasonCode,
        public DateTimeImmutable $occurredAt,
    ) {
        $this->type = 'EXCEPTION_REVIEW_RECORDED';
    }

    public static function fromReview(string $requestId, ApprovalExceptionReview $review): self
    {
        return new self(
            $requestId, $review->id, $review->stageKey, $review->reviewerId,
            $review->handlerKey, $review->ruleKey, $review->ruleVersion,
            $review->automationReason, $review->factsHash, $review->decision,
            $review->reasonCode, $review->reviewedAt,
        );
    }
}
