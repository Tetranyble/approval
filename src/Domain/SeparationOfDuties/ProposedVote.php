<?php

namespace Tetranyble\Approval\Domain\SeparationOfDuties;

class ProposedVote
{
    public function __construct(
        public string $principalId,
        public string $actorId,
    ) {
        if (
            trim($principalId) === '' ||
            trim($actorId) === ''
        ) {
            throw new \InvalidArgumentException(
                'Voting identities are required'
            );
        }
    }
}
