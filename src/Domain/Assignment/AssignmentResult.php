<?php

namespace Tetranyble\Approval\Domain\Assignment;

class AssignmentResult
{
    /** @param non-empty-list<string> $userIds */
    public function __construct(
        public AssignmentStrategy $strategy,
        public array $userIds,
        public bool $hasBusinessOrder,
    ) {}
}
