<?php

namespace Tetranyble\Approval\Application\DTO;

use DateTimeImmutable;
use InvalidArgumentException;
use Tetranyble\Approval\Application\Identity\PublicUuid;

/**
 * Trusted integration event. Its aggregateId and payload can contain private
 * identifiers; a host publisher must not expose them directly over public APIs.
 */
readonly class ApprovalOutboxEvent
{
    /** @param array<string, mixed> $payload */
    public function __construct(
        public string $uuid,
        public string $workspaceId,
        public string $aggregateId,
        public string $eventType,
        public string $idempotencyKey,
        public array $payload,
        public DateTimeImmutable $occurredAt,
    ) {
        PublicUuid::validate($uuid);
        foreach ([$workspaceId, $aggregateId, $eventType, $idempotencyKey] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Outbox event identity is incomplete');
            }
        }
        if (str_starts_with($eventType, 'APPROVAL_TIMEOUT')) {
            throw new InvalidArgumentException('Timeout notifications belong to the timeout delivery worker');
        }
    }
}
