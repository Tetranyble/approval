<?php

namespace Tetranyble\Approval\Domain\Assignment\Resolvers;

use Tetranyble\Approval\Domain\Assignment\AssignmentConfig;
use Tetranyble\Approval\Domain\Assignment\AssignmentContext;
use Tetranyble\Approval\Domain\Assignment\AssignmentResolver;
use Tetranyble\Approval\Domain\Assignment\AssignmentStrategy;
use Tetranyble\Approval\Domain\Assignment\DirectorySnapshot;
use Tetranyble\Approval\Domain\Assignment\DynamicAssigneeProvider;

class DynamicResolver implements AssignmentResolver
{
    /** @var array<string, DynamicAssigneeProvider> */
    private array $providers;

    /** @param list<DynamicAssigneeProvider> $providers */
    public function __construct(array $providers)
    {
        $map = [];

        foreach ($providers as $provider) {
            if (
                ! $provider instanceof DynamicAssigneeProvider ||
                trim($provider->key()) === '' ||
                isset($map[$provider->key()])
            ) {
                throw new \InvalidArgumentException(
                    'Invalid or duplicate dynamic provider'
                );
            }

            $map[$provider->key()] = $provider;
        }

        $this->providers = $map;
    }

    public function strategy(): AssignmentStrategy
    {
        return AssignmentStrategy::DYNAMIC;
    }

    public function resolve(
        AssignmentConfig $config,
        AssignmentContext $context,
        DirectorySnapshot $directory,
    ): array {
        $provider = $this->providers[
        $config->selector
        ] ?? null;

        if ($provider === null) {
            throw new \InvalidArgumentException(
                'Unregistered dynamic assignment provider'
            );
        }

        return $provider->resolve(
            $context,
            $directory
        );
    }
}
