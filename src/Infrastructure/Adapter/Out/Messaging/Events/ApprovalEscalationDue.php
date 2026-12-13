<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events;

use DateTimeImmutable;

/** Explicitly registered escalation handler event; may notify or launch authorized follow-up. */
readonly class ApprovalEscalationDue
{
    public function __construct(
        public string $workspaceId,
        public string $approvalUuid,
        public string $stageKey,
        public string $handlerKey,
        public string $actionId,
        public string $idempotencyKey,
        public DateTimeImmutable $dueAt,
    ) {}
}
