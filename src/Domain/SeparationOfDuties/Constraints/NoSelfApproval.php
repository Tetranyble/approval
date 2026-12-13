<?php

namespace Tetranyble\Approval\Domain\SeparationOfDuties\Constraints;

use Tetranyble\Approval\Domain\SeparationOfDuties\DutyCheck;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyConstraint;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyContext;
use Tetranyble\Approval\Domain\SeparationOfDuties\ProposedVote;

class NoSelfApproval implements DutyConstraint
{
    public function voteViolation(
        DutyContext $context,
        ProposedVote $vote
    ): ?string {
        return (
            $vote->actorId === $context->requesterId ||
            $vote->principalId === $context->requesterId
        )
            ? 'SELF_APPROVAL_FORBIDDEN'
            : null;
    }

    public function completion(
        DutyContext $context
    ): DutyCheck {
        foreach ($context->currentStageVotes() as $vote) {
            if ($this->voteViolation(
                $context,
                new ProposedVote(
                    $vote->principalId,
                    $vote->actorId
                )
            ) !== null) {
                return DutyCheck::violated(
                    'SELF_APPROVAL_RECORDED'
                );
            }
        }

        return DutyCheck::satisfied();
    }
}
