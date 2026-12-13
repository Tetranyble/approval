<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events;

use DateTimeImmutable;

/** One notification intent for one original frozen approval slot. */
readonly class ApprovalActionRequired
{
    public function __construct(
        public string $workspaceId,
        public string $approvalUuid,
        public string $stageKey,
        public string $principalId,
        public string $idempotencyKey,
        public DateTimeImmutable $occurredAt,
    ) {}
}
