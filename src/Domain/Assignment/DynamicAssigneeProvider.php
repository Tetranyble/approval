<?php

namespace Tetranyble\Approval\Domain\Assignment;

interface DynamicAssigneeProvider
{
    public function key(): string;

    /** @return list<string> */
    public function resolve(
        AssignmentContext $context,
        DirectorySnapshot $directory
    ): array;
}
