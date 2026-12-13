<?php

namespace Tetranyble\Approval\Domain\Request;

use DateTimeImmutable;
use Tetranyble\Approval\Domain\Rejection\VetoReview;

readonly class ApprovalVetoReviewRecorded implements ApprovalEvent
{
    public string $type;

    public function __construct(
        public string $requestId,
        public string $reviewId,
        public string $stageKey,
        public string $reviewerId,
        public VetoReview $decision,
        public DateTimeImmutable $occurredAt,
        public ?string $reasonCode,
    ) {
        $this->type = 'VETO_REVIEW_RECORDED';
    }

    public static function fromReview(string $requestId, ApprovalVetoReview $review): self
    {
        return new self(
            $requestId, $review->id, $review->stageKey, $review->reviewerId,
            $review->decision, $review->reviewedAt, $review->reasonCode,
        );
    }
}
