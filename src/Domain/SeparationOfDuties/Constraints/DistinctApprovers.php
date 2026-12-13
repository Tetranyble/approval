<?php

namespace Tetranyble\Approval\Domain\SeparationOfDuties\Constraints;

use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyCheck;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyConstraint;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyContext;
use Tetranyble\Approval\Domain\SeparationOfDuties\ProposedVote;

class DistinctApprovers implements DutyConstraint
{
    public function __construct(
        public int $minimum
    ) {
        if ($minimum < 1) {
            throw new \InvalidArgumentException(
                'Distinct approver minimum must be positive'
            );
        }
    }

    public function voteViolation(
        DutyContext $context,
        ProposedVote $vote
    ): ?string {
        // Duplicate actors are already prohibited
        // by the universal voting-integrity checks.
        return null;
    }

    public function completion(
        DutyContext $context
    ): DutyCheck {
        $actors = [];

        foreach ($context->currentStageVotes() as $vote) {
            if ($vote->vote === Vote::APPROVE) {
                $actors[$vote->actorId] = true;
            }
        }

        return count($actors) >= $this->minimum
            ? DutyCheck::satisfied()
            : DutyCheck::pending(
                'INSUFFICIENT_DISTINCT_APPROVERS'
            );
    }
}
