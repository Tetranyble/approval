<?php

namespace Tetranyble\Approval\Application\Commands;

use Tetranyble\Approval\Domain\Decision\Vote;

class CastApprovalDecision
{
    public function __construct(
        public string $workspaceId,
        public string $requestId,
        public string $stageKey,
        public string $principalId,
        public string $actorId,
        public Vote $vote,
        public string $commandKey,
        public ?string $reasonCode = null,
    ) {
        foreach ([$workspaceId, $requestId, $stageKey, $principalId, $actorId, $commandKey] as $value) {
            if (trim($value) === '') {
                throw new \InvalidArgumentException('Decision command contains an empty identifier');
            }
        }
    }
}
