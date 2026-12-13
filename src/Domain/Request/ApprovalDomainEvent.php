<?php

namespace Tetranyble\Approval\Domain\Request;

use DateTimeImmutable;

class ApprovalDomainEvent implements ApprovalEvent
{
    public function __construct(
        public string $requestId,
        public string $type,
        public DateTimeImmutable $occurredAt,
        public ?string $stageKey = null,
        public ?string $reasonCode = null,
        public ?string $actorId = null,
        public ?string $comment = null,
    ) {}
}
