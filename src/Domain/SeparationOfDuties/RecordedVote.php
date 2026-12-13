<?php

namespace Tetranyble\Approval\Domain\SeparationOfDuties;

use DateTimeImmutable;
use Tetranyble\Approval\Domain\Decision\Vote;

class RecordedVote
{
    public function __construct(
        public string $workflowInstanceId,
        public string $stageKey,
        public string $principalId,
        public string $actorId,
        public Vote $vote,
        public DateTimeImmutable $decidedAt,
    ) {
        foreach ([
            $workflowInstanceId,
            $stageKey,
            $principalId,
            $actorId,
        ] as $id) {
            if (trim($id) === '') {
                throw new \InvalidArgumentException(
                    'Recorded vote identifiers are required'
                );
            }
        }
    }
}
