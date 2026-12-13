<?php

namespace Tetranyble\Approval\Domain\SeparationOfDuties\Constraints;

use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyCheck;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyConstraint;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyContext;
use Tetranyble\Approval\Domain\SeparationOfDuties\ProposedVote;

class MakerChecker implements DutyConstraint
{
    public function voteViolation(
        DutyContext $context,
        ProposedVote $vote
    ): ?string {
        return (
            $vote->actorId === $context->makerId ||
            $vote->principalId === $context->makerId
        )
            ? 'MAKER_CANNOT_CHECK'
            : null;
    }

    public function completion(
        DutyContext $context
    ): DutyCheck {
        $independentApproval = false;

        foreach ($context->currentStageVotes() as $vote) {
            if ($this->voteViolation(
                $context,
                new ProposedVote(
                    $vote->principalId,
                    $vote->actorId
                )
            ) !== null) {
                return DutyCheck::violated(
                    'MAKER_DECISION_RECORDED'
                );
            }

            if ($vote->vote === Vote::APPROVE) {
                $independentApproval = true;
            }
        }

        return $independentApproval
            ? DutyCheck::satisfied()
            : DutyCheck::pending(
                'INDEPENDENT_CHECKER_REQUIRED'
            );
    }
}
