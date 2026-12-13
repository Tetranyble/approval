<?php

namespace Tetranyble\Approval\Domain\SeparationOfDuties;

interface DutyConstraint
{
    /**
     * Returns a reason code when a proposed vote
     * violates this constraint; otherwise null.
     */
    public function voteViolation(
        DutyContext $context,
        ProposedVote $vote
    ): ?string;

    /**
     * Determines whether the recorded stage decisions
     * satisfy this separation-of-duties requirement.
     */
    public function completion(
        DutyContext $context
    ): DutyCheck;
}
