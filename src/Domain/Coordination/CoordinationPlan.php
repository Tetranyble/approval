<?php

namespace Tetranyble\Approval\Domain\Coordination;

class CoordinationPlan
{
    /**
     * @param  list<string>  $actionableApproverIds
     * @param  list<string>  $queuedApproverIds
     * @param  list<string>  $decidedApproverIds
     */
    public function __construct(
        public array $actionableApproverIds,
        public array $queuedApproverIds,
        public array $decidedApproverIds,
    ) {}

    public function canAct(string $approverId): bool
    {
        return in_array(
            $approverId,
            $this->actionableApproverIds,
            true
        );
    }
}
