<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events;

use DateTimeImmutable;

/** Delivered by the timeout worker, not the general lifecycle dispatcher. */
readonly class ApprovalReminderDue
{
    public function __construct(
        public string $workspaceId,
        public string $approvalUuid,
        public string $stageKey,
        public string $actionId,
        public string $idempotencyKey,
        public DateTimeImmutable $dueAt,
    ) {}
}
