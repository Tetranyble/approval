<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence\Records;

use DateTimeImmutable;
use InvalidArgumentException;

readonly class OutboxMessage
{
    /** @param array<string, mixed> $payload */
    public function __construct(
        public string $id,
        public string $workspaceId,
        public string $aggregateId,
        public string $eventType,
        public string $idempotencyKey,
        public array $payload,
        public DateTimeImmutable $occurredAt,
    ) {
        foreach ([$id, $workspaceId, $aggregateId, $eventType, $idempotencyKey] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Outbox message identity is missing');
            }
        }

        json_encode($payload, JSON_THROW_ON_ERROR);
    }
}
