<?php

namespace Tetranyble\Approval\Domain\SeparationOfDuties;

use DateTimeImmutable;
use Tetranyble\Approval\Domain\Assignment\DirectorySnapshot;
use Tetranyble\Approval\Domain\Decision\Vote;

class DutyContext
{
    /** @param list<RecordedVote> $recordedVotes */
    public function __construct(
        public string $workflowInstanceId,
        public string $stageKey,
        public string $scopeKey,
        public string $requesterId,
        public string $makerId,
        public DateTimeImmutable $asOf,
        public DirectorySnapshot $directory,
        public array $recordedVotes,
    ) {
        foreach ([
            $workflowInstanceId,
            $stageKey,
            $scopeKey,
            $requesterId,
            $makerId,
        ] as $id) {
            if (trim($id) === '') {
                throw new \InvalidArgumentException(
                    'Duty context identifiers are required'
                );
            }
        }

        if (! array_is_list($recordedVotes)) {
            throw new \InvalidArgumentException(
                'Recorded decisions must be an ordered list'
            );
        }

        $slots = [];
        $actors = [];

        foreach ($recordedVotes as $vote) {
            if (
                ! $vote instanceof RecordedVote ||
                $vote->workflowInstanceId !== $workflowInstanceId
            ) {
                throw new \InvalidArgumentException(
                    'Untrusted or cross-workflow vote'
                );
            }

            if ($vote->decidedAt > $asOf) {
                throw new \InvalidArgumentException(
                    'Vote timestamp is after evaluation time'
                );
            }

            // Within each stage, one effective vote
            // per principal and one per actual actor.
            if (
                isset(
                    $slots[$vote->stageKey][$vote->principalId]
                ) ||
                isset(
                    $actors[$vote->stageKey][$vote->actorId]
                )
            ) {
                throw new \InvalidArgumentException(
                    'Repeated voting slot or actor within stage'
                );
            }

            $slots[$vote->stageKey][$vote->principalId] = true;
            $actors[$vote->stageKey][$vote->actorId] = true;
        }
    }

    /** @return list<RecordedVote> */
    public function currentStageVotes(): array
    {
        return array_values(array_filter(
            $this->recordedVotes,
            fn (RecordedVote $vote): bool => $vote->stageKey === $this->stageKey
        ));
    }

    /** @return list<RecordedVote> */
    public function approvalsFrom(
        array $stageKeys
    ): array {
        return array_values(array_filter(
            $this->recordedVotes,
            fn (RecordedVote $vote): bool => in_array(
                $vote->stageKey,
                $stageKeys,
                true
            ) &&
                $vote->vote === Vote::APPROVE
        ));
    }
}
