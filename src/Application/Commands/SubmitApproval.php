<?php

namespace Tetranyble\Approval\Application\Commands;

class SubmitApproval
{
    public function __construct(
        public string $workspaceId,
        public string $workflowKey,
        public string $subjectType,
        public string $subjectId,
        public string $actorId,
        public string $commandKey,
    ) {
        foreach (get_object_vars($this) as $field => $value) {
            if (trim($value) === '') {
                throw new \InvalidArgumentException("Required submit field: {$field}");
            }
        }
    }
}
