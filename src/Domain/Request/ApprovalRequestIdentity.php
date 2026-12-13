<?php

namespace Tetranyble\Approval\Domain\Request;

class ApprovalRequestIdentity
{
    public function __construct(
        public string $id,
        public string $workspaceId,
        public string $workflowKey,
        public string $workflowVersionId,
        public string $subjectType,
        public string $subjectId,
        public string $requesterId,
        public string $makerId,
    ) {
        foreach (get_object_vars($this) as $field => $value) {
            if (trim($value) === '') {
                throw new \InvalidArgumentException(
                    "Required request identity: {$field}"
                );
            }
        }

        if (str_contains($id, ':')) {
            throw new \InvalidArgumentException(
                'Request ID cannot contain a colon'
            );
        }
    }
}
