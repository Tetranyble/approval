<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events;

use DateTimeImmutable;

/** Handler key is a routing hint, not evidence of reviewer authorization. */
readonly class ApprovalExceptionReviewRequired
{
    public function __construct(
        public string $workspaceId,
        public string $approvalUuid,
        public string $stageKey,
        public string $handlerKey,
        public string $idempotencyKey,
        public DateTimeImmutable $occurredAt,
    ) {}
}
