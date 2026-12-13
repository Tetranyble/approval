<?php

namespace Tetranyble\Approval\Domain\SeparationOfDuties;

class DutyEvaluator
{
    /** @param list<DutyConstraint> $constraints */
    public function __construct(
        private array $constraints
    ) {
        if (! array_is_list($constraints)) {
            throw new \InvalidArgumentException(
                'Constraints must be a list'
            );
        }

        foreach ($constraints as $constraint) {
            if (! $constraint instanceof DutyConstraint) {
                throw new \InvalidArgumentException(
                    'Unsupported duty constraint'
                );
            }
        }
    }

    public function assessVote(
        DutyContext $context,
        ProposedVote $proposed
    ): VoteAssessment {
        $reasons = [];

        $principal = $context->directory->find(
            $proposed->principalId
        );

        $actor = $context->directory->find(
            $proposed->actorId
        );

        if (
            $principal === null ||
            ! $principal->active ||
            $actor === null ||
            ! $actor->active
        ) {
            return new VoteAssessment(
                false,
                ['ACTOR_OR_PRINCIPAL_INACTIVE']
            );
        }

        // These are mandatory integrity rules,
        // even if no SoD constraints are configured.
        foreach ($context->currentStageVotes() as $recorded) {
            if (
                $recorded->principalId ===
                $proposed->principalId
            ) {
                $reasons[] = 'APPROVAL_SLOT_ALREADY_USED';
            }

            if (
                $recorded->actorId ===
                $proposed->actorId
            ) {
                $reasons[] = 'ACTOR_ALREADY_VOTED';
            }
        }

        foreach ($this->constraints as $constraint) {
            $reason = $constraint->voteViolation(
                $context,
                $proposed
            );

            if ($reason !== null) {
                $reasons[] = $reason;
            }
        }

        $reasons = array_values(array_unique($reasons));

        return new VoteAssessment(
            $reasons === [],
            $reasons
        );
    }

    public function assessCompletion(
        DutyContext $context
    ): CompletionAssessment {
        $pending = [];
        $violated = [];

        foreach ($this->constraints as $constraint) {
            $check = $constraint->completion($context);

            if ($check->status === DutyStatus::VIOLATED) {
                $violated[] = $check->reason;
            } elseif (
                $check->status === DutyStatus::PENDING
            ) {
                $pending[] = $check->reason;
            }
        }

        // Violations take precedence over pending rules.
        if ($violated !== []) {
            return new CompletionAssessment(
                DutyStatus::VIOLATED,
                array_values(array_unique($violated))
            );
        }

        if ($pending !== []) {
            return new CompletionAssessment(
                DutyStatus::PENDING,
                array_values(array_unique($pending))
            );
        }

        return new CompletionAssessment(
            DutyStatus::SATISFIED
        );
    }
}
