<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence\Records;

use DateTimeImmutable;
use DomainException;
use JsonException;
use Tetranyble\Approval\Application\DTO\ApprovalOutboxEvent;

/** A leased database record; raw JSON is parsed after the row has been claimed. */
readonly class GeneralOutboxLease
{
    public function __construct(
        public int $outboxRowId,
        public string $leaseToken,
        public int $attempt,
        public string $uuid,
        public string $workspaceId,
        public string $aggregateId,
        public string $eventType,
        public string $idempotencyKey,
        public string $payloadJson,
        public DateTimeImmutable $occurredAt,
    ) {
        if ($outboxRowId < 1 || $attempt < 1 || trim($leaseToken) === '') {
            throw new DomainException('Malformed outbox lease');
        }
    }

    public function toEvent(): ApprovalOutboxEvent
    {
        try {
            $payload = json_decode($this->payloadJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new DomainException('Outbox event payload is invalid JSON', previous: $exception);
        }
        if (! is_array($payload) || ($payload !== [] && array_is_list($payload))) {
            throw new DomainException('Outbox event payload must be a JSON object');
        }
        if (isset($payload['workspace_id']) && $payload['workspace_id'] !== $this->workspaceId) {
            throw new DomainException('Outbox workspace does not match event payload');
        }
        if (isset($payload['request_id']) && $payload['request_id'] !== $this->aggregateId) {
            throw new DomainException('Outbox aggregate does not match event payload');
        }

        return new ApprovalOutboxEvent(
            $this->uuid, $this->workspaceId, $this->aggregateId, $this->eventType,
            $this->idempotencyKey, $payload, $this->occurredAt,
        );
    }
}
