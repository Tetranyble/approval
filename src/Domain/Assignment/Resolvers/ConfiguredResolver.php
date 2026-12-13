<?php

namespace Tetranyble\Approval\Domain\Assignment\Resolvers;

use DomainException;
use Tetranyble\Approval\Domain\Assignment\AssignmentConfig;
use Tetranyble\Approval\Domain\Assignment\AssignmentContext;
use Tetranyble\Approval\Domain\Assignment\AssignmentResolver;
use Tetranyble\Approval\Domain\Assignment\AssignmentStrategy;
use Tetranyble\Approval\Domain\Assignment\DirectorySnapshot;

class ConfiguredResolver implements AssignmentResolver
{
    public function strategy(): AssignmentStrategy
    {
        return AssignmentStrategy::CONFIGURED;
    }

    public function resolve(AssignmentConfig $config, AssignmentContext $context, DirectorySnapshot $directory): array
    {
        $actors = [];
        foreach ($config->positions as $position) {
            $actor = $context->positionActors[$position->key] ?? null;
            if (! is_string($actor) || ! ($directory->find($actor)?->active ?? false)) {
                throw new DomainException('Missing or inactive signatory for position '.$position->key);
            }
            $actors[] = $actor;
        }

        return array_values(array_unique($actors, SORT_STRING));
    }
}
