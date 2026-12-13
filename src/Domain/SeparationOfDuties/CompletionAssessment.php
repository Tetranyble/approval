<?php

namespace Tetranyble\Approval\Domain\SeparationOfDuties;

class CompletionAssessment
{
    /** @param list<string> $reasonCodes */
    public function __construct(
        public DutyStatus $status,
        public array $reasonCodes = [],
    ) {}
}
