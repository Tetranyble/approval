<?php

namespace Tetranyble\Approval\Domain\Authorization;

class AutomatedEvaluation
{
    public function __construct(
        public AutomatedOutcome $outcome,
        public string $reasonCode,
    ) {
        if (! preg_match(
            '/^[A-Z][A-Z0-9_]{0,79}$/D',
            $reasonCode
        )) {
            throw new \InvalidArgumentException(
                'Invalid automation reason code'
            );
        }
    }
}
