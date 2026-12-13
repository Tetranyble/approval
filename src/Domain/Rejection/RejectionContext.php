<?php

namespace Tetranyble\Approval\Domain\Rejection;

use Tetranyble\Approval\Domain\Decision\DecisionContext;
use Tetranyble\Approval\Domain\Decision\DecisionStatus;

class RejectionContext
{
    /**
     * @param  array<string|int, VetoReview>  $vetoReviews
     * @param  array<string, bool>  $facts
     */
    public function __construct(
        public DecisionContext $decision,
        public DecisionStatus $decisionStatus,
        public array $vetoReviews = [],
        public array $facts = [],
    ) {
        foreach ($vetoReviews as $id => $review) {
            if (
                (! is_string($id) && ! is_int($id)) ||
                trim((string) $id) === '' ||
                ! $review instanceof VetoReview
            ) {
                throw new \InvalidArgumentException(
                    'Invalid veto review'
                );
            }
        }

        foreach ($facts as $name => $value) {
            if (
                ! is_string($name) ||
                trim($name) === '' ||
                ! is_bool($value)
            ) {
                throw new \InvalidArgumentException(
                    'Invalid trusted fact'
                );
            }
        }
    }

    public function flag(string $name): bool
    {
        if (! array_key_exists($name, $this->facts)) {
            throw new \InvalidArgumentException(
                "Missing trusted fact: {$name}"
            );
        }

        return $this->facts[$name];
    }
}
