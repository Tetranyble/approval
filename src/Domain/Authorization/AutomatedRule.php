<?php

namespace Tetranyble\Approval\Domain\Authorization;

interface AutomatedRule
{
    public function key(): string;

    public function version(): int;

    public function evaluate(
        AutomationFacts $facts
    ): AutomatedEvaluation;
}
