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
        public ?string $predecessorId = null,
        public ?string $signatureFingerprint = null,
    ) {
        foreach (get_object_vars($this) as $field => $value) {
            if ($value !== null && trim($value) === '') {
                throw new \InvalidArgumentException(
                    "Required request identity: {$field}"
                );
            }
        }

        if ($predecessorId === $id || ($predecessorId !== null && str_contains($predecessorId, ':'))) {
            throw new \InvalidArgumentException('Invalid predecessor request identity');
        }
        if ($signatureFingerprint !== null && ! preg_match('/^[a-f0-9]{64}$/D', $signatureFingerprint)) {
            throw new \InvalidArgumentException('Invalid signature fingerprint');
        }

        if (str_contains($id, ':')) {
            throw new \InvalidArgumentException(
                'Request ID cannot contain a colon'
            );
        }
    }
}
