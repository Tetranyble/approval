<?php

namespace Tetranyble\Approval\Application\DTO;

use DateTimeImmutable;
use InvalidArgumentException;

/** Approval authorizes the business operation; it does not execute it. */
readonly class ApprovedBusinessAction
{
    public function __construct(
        public string $workspaceId,
        public string $requestId,
        public string $workflowKey,
        public string $workflowVersionId,
        public string $subjectType,
        public string $subjectId,
        public string $idempotencyKey,
        public DateTimeImmutable $authorizedAt,
    ) {
        foreach ([$workspaceId, $requestId, $workflowKey, $workflowVersionId, $subjectType, $subjectId, $idempotencyKey] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Business execution action identity is missing');
            }
        }
    }
}
