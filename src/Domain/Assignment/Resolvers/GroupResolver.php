<?php

namespace Tetranyble\Approval\Domain\Assignment\Resolvers;

use Tetranyble\Approval\Domain\Assignment\AssignmentConfig;
use Tetranyble\Approval\Domain\Assignment\AssignmentContext;
use Tetranyble\Approval\Domain\Assignment\AssignmentResolver;
use Tetranyble\Approval\Domain\Assignment\AssignmentStrategy;
use Tetranyble\Approval\Domain\Assignment\DirectorySnapshot;

class GroupResolver implements AssignmentResolver
{
    public function strategy(): AssignmentStrategy
    {
        return AssignmentStrategy::GROUP;
    }

    public function resolve(
        AssignmentConfig $config,
        AssignmentContext $context,
        DirectorySnapshot $directory,
    ): array {
        $ids = [];

        foreach ($directory->people() as $person) {
            if (! $person->active) {
                continue;
            }

            foreach ($person->groups as $membership) {
                if ($membership->matches(
                    $config->selector,
                    $context->scopeKey,
                    $context->asOf
                )) {
                    $ids[] = $person->id;
                    break;
                }
            }
        }

        sort($ids, SORT_STRING);

        return $ids;
    }
}
