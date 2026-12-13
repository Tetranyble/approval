<?php

namespace Tetranyble\Approval\Domain\Routing;

class RoutingTransition
{
    public function __construct(
        public string $stageId,
        public StageState $to,
        public string $reason,
    ) {}
}
