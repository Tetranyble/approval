<?php

namespace Tetranyble\Approval\Application\Commands;

use InvalidArgumentException;
use Tetranyble\Approval\Domain\Authorization\ExceptionReviewDecision;

readonly class RecordApprovalExceptionReview
{
    public function __construct(
        public string $workspaceId,
        public string $requestId,
        public string $stageKey,
        public string $actorId,
        public ExceptionReviewDecision $decision,
        public string $reasonCode,
        public string $commandKey,
    ) {
        foreach ([$workspaceId, $requestId, $stageKey, $actorId, $commandKey] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Exception review command identity required');
            }
        }
        if (! preg_match('/^[A-Z][A-Z0-9_]{0,79}$/D', $reasonCode)) {
            throw new InvalidArgumentException('Exception review reason code must be explicit');
        }
    }
}
