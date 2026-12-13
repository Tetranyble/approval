<?php

namespace Tetranyble\Approval\Domain\Routing;

class StageDefinition
{
    /**
     * @param  list<StageDependency>  $dependencies
     */
    public function __construct(
        public string $id,
        public array $dependencies = [],
        public ?ActivationCondition $condition = null,
    ) {
        if (trim($id) === '') {
            throw new \InvalidArgumentException(
                'Stage ID is required'
            );
        }

        foreach ($dependencies as $dependency) {
            if (! $dependency instanceof StageDependency) {
                throw new \InvalidArgumentException(
                    'Invalid stage dependency'
                );
            }
        }
    }
}
