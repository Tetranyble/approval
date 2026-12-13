<?php

namespace Tetranyble\Approval\Domain\SeparationOfDuties;

class VoteAssessment
{
    /** @param list<string> $reasonCodes */
    public function __construct(
        public bool $permitted,
        public array $reasonCodes = [],
    ) {}
}
