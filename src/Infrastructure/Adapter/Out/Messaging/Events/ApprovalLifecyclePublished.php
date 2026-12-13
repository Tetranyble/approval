<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events;

use DateTimeImmutable;

/** Host-only event. Identifies the request by public ULID, not internal database IDs. */
readonly class ApprovalLifecyclePublished
{
    /** @param array<string, string|null> $context Explicitly allowlisted values only. */
    public function __construct(
        public string $workspaceId,
        public string $approvalUuid,
        public string $eventType,
        public string $idempotencyKey,
        public DateTimeImmutable $occurredAt,
        public ?string $stageKey,
        public ?string $requesterId,
        public array $context = [],
    ) {}
}
