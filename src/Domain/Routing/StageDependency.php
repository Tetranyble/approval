<?php

namespace Tetranyble\Approval\Domain\Routing;

class StageDependency
{
    public function __construct(
        public string $stageId,
        public bool $allowSkipped = false,
    ) {
        if (trim($stageId) === '') {
            throw new \InvalidArgumentException(
                'Dependency stage ID is required'
            );
        }
    }
}
