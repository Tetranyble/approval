<?php

namespace Tetranyble\Approval\Domain\Assignment\Resolvers;

use DomainException;
use Tetranyble\Approval\Domain\Assignment\AssignmentConfig;
use Tetranyble\Approval\Domain\Assignment\AssignmentContext;
use Tetranyble\Approval\Domain\Assignment\AssignmentResolver;
use Tetranyble\Approval\Domain\Assignment\AssignmentStrategy;
use Tetranyble\Approval\Domain\Assignment\DirectorySnapshot;

class HierarchyResolver implements AssignmentResolver
{
    public function strategy(): AssignmentStrategy
    {
        return AssignmentStrategy::HIERARCHY;
    }

    public function resolve(
        AssignmentConfig $config,
        AssignmentContext $context,
        DirectorySnapshot $directory,
    ): array {
        $person = $directory->find(
            $context->requesterId
        );

        if ($person === null) {
            throw new DomainException(
                'Requester not found in trusted directory'
            );
        }

        $visited = [$person->id => true];

        for ($i = 0; $i < $config->level; $i++) {
            if ($person->managerId === null) {
                return [];
            }

            if (isset($visited[$person->managerId])) {
                throw new DomainException(
                    'Cyclic reporting hierarchy'
                );
            }

            $visited[$person->managerId] = true;

            $person = $directory->find(
                $person->managerId
            );

            if ($person === null) {
                throw new DomainException(
                    'Reporting hierarchy is incomplete'
                );
            }
        }

        return [$person->id];
    }
}
