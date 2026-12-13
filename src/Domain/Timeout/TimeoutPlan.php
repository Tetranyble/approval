<?php

namespace Tetranyble\Approval\Domain\Timeout;

class TimeoutPlan
{
    /** @param list<TimeoutActionIntent> $actions */
    public function __construct(
        public array $actions
    ) {}

    public function hasExpiry(): bool
    {
        foreach ($this->actions as $action) {
            if ($action->type === TimeoutActionType::EXPIRE) {
                return true;
            }
        }

        return false;
    }
}
