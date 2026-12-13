<?php

namespace Tetranyble\Approval\Application\Commands;

use InvalidArgumentException;

class ResubmitApproval
{
    public function __construct(
        public string $workspaceId,
        public string $requestId,
        public string $actorId,
        public string $commandKey,
    ) {
        foreach (get_object_vars($this) as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Resubmission command contains an empty field');
            }
        }
    }
}
