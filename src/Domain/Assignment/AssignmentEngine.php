<?php

namespace Tetranyble\Approval\Domain\Assignment;

use DomainException;

class AssignmentEngine
{
    /** @var array<string, AssignmentResolver> */
    private array $resolvers;

    /** @param list<AssignmentResolver> $resolvers */
    public function __construct(array $resolvers)
    {
        $byStrategy = [];

        foreach ($resolvers as $resolver) {
            if (! $resolver instanceof AssignmentResolver) {
                throw new \InvalidArgumentException(
                    'Invalid assignment resolver'
                );
            }

            $key = $resolver->strategy()->value;

            if (isset($byStrategy[$key])) {
                throw new \InvalidArgumentException(
                    "Duplicate resolver: {$key}"
                );
            }

            $byStrategy[$key] = $resolver;
        }

        $byStrategy[AssignmentStrategy::CONFIGURED->value] ??= new Resolvers\ConfiguredResolver;

        foreach (AssignmentStrategy::cases() as $strategy) {
            if (! isset($byStrategy[$strategy->value])) {
                throw new \InvalidArgumentException(
                    "Missing resolver: {$strategy->value}"
                );
            }
        }

        $this->resolvers = $byStrategy;
    }

    public function resolve(
        AssignmentConfig $config,
        AssignmentContext $context,
        DirectorySnapshot $directory,
    ): AssignmentResult {
        if ($directory->workspaceId !== $context->workspaceId) {
            throw new DomainException(
                'Directory workspace does not match approval workspace'
            );
        }

        $selected = $this
            ->resolvers[$config->strategy->value]
            ->resolve($config, $context, $directory);

        $seen = [];
        $result = [];

        foreach ($selected as $id) {
            if (! is_string($id) || $id === '') {
                throw new DomainException(
                    'Resolver returned an invalid user ID'
                );
            }

            $person = $directory->find($id);

            if ($person === null || ! $person->active) {
                throw new DomainException(
                    "Resolver returned missing or inactive user: {$id}"
                );
            }

            if (! isset($seen[$id])) {
                $seen[$id] = true;
                $result[] = $id;
            }
        }

        if ($result === []) {
            throw new DomainException(
                'No eligible approvers were resolved'
            );
        }

        return new AssignmentResult(
            $config->strategy,
            $result,
            in_array($config->strategy, [
                AssignmentStrategy::USER,
                AssignmentStrategy::HIERARCHY,
            ], true),
        );
    }
}
