<?php

namespace Tetranyble\Approval\Application\Commands;

class CancelApproval
{
    public function __construct(
        public string $workspaceId,
        public string $requestId,
        public string $actorId,
        public string $reasonCode,
        public string $commandKey,
    ) {
        foreach (get_object_vars($this) as $name => $value) {
            if (trim($value) === '') {
                throw new \InvalidArgumentException("Required cancellation field: {$name}");
            }
        }
    }
}
