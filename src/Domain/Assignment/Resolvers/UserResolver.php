<?php

namespace Tetranyble\Approval\Domain\Assignment\Resolvers;

use Tetranyble\Approval\Domain\Assignment\AssignmentConfig;
use Tetranyble\Approval\Domain\Assignment\AssignmentContext;
use Tetranyble\Approval\Domain\Assignment\AssignmentResolver;
use Tetranyble\Approval\Domain\Assignment\AssignmentStrategy;
use Tetranyble\Approval\Domain\Assignment\DirectorySnapshot;

class UserResolver implements AssignmentResolver
{
    public function strategy(): AssignmentStrategy
    {
        return AssignmentStrategy::USER;
    }

    public function resolve(
        AssignmentConfig $config,
        AssignmentContext $context,
        DirectorySnapshot $directory,
    ): array {
        return $config->userIds;
    }
}
