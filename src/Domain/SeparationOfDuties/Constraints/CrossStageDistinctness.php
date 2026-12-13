<?php

namespace Tetranyble\Approval\Domain\SeparationOfDuties\Constraints;

use Tetranyble\Approval\Domain\SeparationOfDuties\DutyCheck;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyConstraint;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyContext;
use Tetranyble\Approval\Domain\SeparationOfDuties\ProposedVote;

class CrossStageDistinctness implements DutyConstraint
{
    /** @param non-empty-list<string> $priorStageKeys */
    public function __construct(
        public array $priorStageKeys
    ) {
        if (
            $priorStageKeys === [] ||
            ! array_is_list($priorStageKeys)
        ) {
            throw new \InvalidArgumentException(
                'Prior stages required'
            );
        }

        $seen = [];

        foreach ($priorStageKeys as $stage) {
            if (
                ! is_string($stage) ||
                trim($stage) === '' ||
                isset($seen[$stage])
            ) {
                throw new \InvalidArgumentException(
                    'Invalid prior stage'
                );
            }

            $seen[$stage] = true;
        }
    }

    public function voteViolation(
        DutyContext $context,
        ProposedVote $vote
    ): ?string {
        if (in_array(
            $context->stageKey,
            $this->priorStageKeys,
            true
        )) {
            throw new \InvalidArgumentException(
                'Constraint cannot reference its own stage'
            );
        }

        foreach (
            $context->approvalsFrom(
                $this->priorStageKeys
            ) as $prior
        ) {
            $priorParticipants = [
                $prior->actorId,
                $prior->principalId,
            ];

            if (
                in_array(
                    $vote->actorId,
                    $priorParticipants,
                    true
                ) ||
                in_array(
                    $vote->principalId,
                    $priorParticipants,
                    true
                )
            ) {
                return 'CROSS_STAGE_ACTOR_REUSE';
            }
        }

        return null;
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
                    'CROSS_STAGE_ACTOR_REUSE_RECORDED'
                );
            }
        }

        return DutyCheck::satisfied();
    }
}
