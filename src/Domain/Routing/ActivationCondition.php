<?php

namespace Tetranyble\Approval\Domain\Routing;

interface ActivationCondition
{
    public function matches(
        RoutingFacts $facts
    ): bool;
}
