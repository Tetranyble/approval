<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence\Records;

use DateTimeImmutable;
use InvalidArgumentException;

class AuditEntry
{
    /** @param array<string, mixed> $payload */
    public function __construct(
        public string $workspaceId,
        public string $requestId,
        public int $eventSequence,
        public string $eventType,
        public DateTimeImmutable $occurredAt,
        public array $payload,
    ) {
        if (
            trim($workspaceId) === '' ||
            trim($requestId) === '' ||
            trim($eventType) === '' ||
            $eventSequence < 1
        ) {
            throw new InvalidArgumentException(
                'Invalid audit event identity'
            );
        }

        try {
            json_encode($payload, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidArgumentException(
                'Audit payload must be JSON-compatible',
                previous: $e
            );
        }
    }
}
