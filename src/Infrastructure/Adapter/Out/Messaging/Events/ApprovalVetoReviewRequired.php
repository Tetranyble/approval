<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events;

use DateTimeImmutable;

/** Host-only notification intent for a designated, as-yet-undecided veto reviewer. */
readonly class ApprovalVetoReviewRequired
{
    public function __construct(
        public string $workspaceId,
        public string $approvalUuid,
        public string $stageKey,
        public string $reviewerId,
        public string $idempotencyKey,
        public DateTimeImmutable $occurredAt,
    ) {}
}
