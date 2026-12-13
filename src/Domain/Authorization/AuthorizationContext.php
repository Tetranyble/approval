<?php

namespace Tetranyble\Approval\Domain\Authorization;

use Tetranyble\Approval\Domain\Decision\DecisionStatus;

class AuthorizationContext
{
    public function __construct(
        public string $stageInstanceId,
        public ?DecisionStatus $humanDecisionStatus,
        public bool $mandatoryHumanApproval,
        public AutomationFacts $facts,
    ) {
        if (trim($stageInstanceId) === '') {
            throw new \InvalidArgumentException(
                'Stage instance ID is required'
            );
        }
    }
}
