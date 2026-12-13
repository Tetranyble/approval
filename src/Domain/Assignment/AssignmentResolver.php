<?php

namespace Tetranyble\Approval\Domain\Assignment;

interface AssignmentResolver
{
    public function strategy(): AssignmentStrategy;

    /** @return list<string> */
    public function resolve(
        AssignmentConfig $config,
        AssignmentContext $context,
        DirectorySnapshot $directory,
    ): array;
}
