<?php

namespace Tetranyble\Approval\Domain\Rejection\Policies;

use Tetranyble\Approval\Domain\Rejection\RejectionContext;
use Tetranyble\Approval\Domain\Rejection\RejectionPolicy;
use Tetranyble\Approval\Domain\Rejection\RejectionResult;
use Tetranyble\Approval\Domain\Rejection\VetoReview;

class VetoPolicy implements RejectionPolicy
{
    /** @param non-empty-list<string> $reviewerIds */
    public function __construct(
        private array $reviewerIds
    ) {}

    public function evaluate(
        RejectionContext $context
    ): RejectionResult {
        $allowed = array_fill_keys(
            $this->reviewerIds,
            true
        );

        foreach ($context->vetoReviews as $id => $review) {
            if (! isset($allowed[$id])) {
                throw new \InvalidArgumentException(
                    'Review from non-designated veto authority'
                );
            }
        }

        // Any veto terminates the stage.
        foreach ($this->reviewerIds as $id) {
            if (
                ($context->vetoReviews[$id] ?? null)
                === VetoReview::VETOED
            ) {
                return RejectionResult::reject(
                    'VETO_RECORDED'
                );
            }
        }

        // Required clearance must be explicit.
        foreach ($this->reviewerIds as $id) {
            if (
                ! array_key_exists(
                    $id,
                    $context->vetoReviews
                )
            ) {
                return RejectionResult::hold(
                    'VETO_CLEARANCE_PENDING'
                );
            }
        }

        return RejectionResult::noBlock();
    }
}
