<?php

namespace Tetranyble\Approval\Domain\SeparationOfDuties\Constraints;

use DateTimeImmutable;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyCheck;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyConstraint;
use Tetranyble\Approval\Domain\SeparationOfDuties\DutyContext;
use Tetranyble\Approval\Domain\SeparationOfDuties\ProposedVote;

class ConflictingRoles implements DutyConstraint
{
    /** @param non-empty-list<RoleConflict> $pairs */
    public function __construct(
        public array $pairs
    ) {
        if ($pairs === [] || ! array_is_list($pairs)) {
            throw new \InvalidArgumentException(
                'Role conflict pairs are required'
            );
        }

        foreach ($pairs as $pair) {
            if (! $pair instanceof RoleConflict) {
                throw new \InvalidArgumentException(
                    'Invalid role conflict pair'
                );
            }
        }
    }

    public function voteViolation(
        DutyContext $context,
        ProposedVote $vote
    ): ?string {
        foreach (array_unique([
            $vote->actorId,
            $vote->principalId,
        ]) as $userId) {
            if ($this->hasConflict(
                $context,
                $userId,
                $context->asOf
            )) {
                return 'CONFLICTING_ROLES';
            }
        }

        return null;
    }

    public function completion(
        DutyContext $context
    ): DutyCheck {
        foreach ($context->currentStageVotes() as $vote) {
            foreach (array_unique([
                $vote->actorId,
                $vote->principalId,
            ]) as $userId) {
                if ($this->hasConflict(
                    $context,
                    $userId,
                    $vote->decidedAt
                )) {
                    return DutyCheck::violated(
                        'CONFLICTING_ROLES_RECORDED'
                    );
                }
            }
        }

        return DutyCheck::satisfied();
    }

    private function hasConflict(
        DutyContext $context,
        string $userId,
        DateTimeImmutable $asOf
    ): bool {
        $person = $context->directory->find($userId);

        if ($person === null) {
            throw new \InvalidArgumentException(
                'Missing identity in trusted directory'
            );
        }

        foreach ($this->pairs as $pair) {
            $first = false;
            $second = false;

            foreach ($person->roles as $membership) {
                $first = $first || $membership->matches(
                    $pair->first,
                    $context->scopeKey,
                    $asOf
                );

                $second = $second || $membership->matches(
                    $pair->second,
                    $context->scopeKey,
                    $asOf
                );
            }

            if ($first && $second) {
                return true;
            }
        }

        return false;
    }
}
