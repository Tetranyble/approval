<?php

namespace Tetranyble\Approval\Application\DTO;

use DateTimeImmutable;

readonly class DelegationEventRecord
{
    public function __construct(
        public string $uuid,
        public string $eventType,
        public string $actorId,
        public string $reasonCode,
        public DateTimeImmutable $occurredAt,
    ) {}
}
