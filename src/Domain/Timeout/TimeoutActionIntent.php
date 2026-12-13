<?php

namespace Tetranyble\Approval\Domain\Timeout;

use DateTimeImmutable;

class TimeoutActionIntent
{
    public function __construct(
        public string $stageInstanceId,
        public string $actionId,
        public TimeoutActionType $type,
        public DateTimeImmutable $dueAt,
        public string $idempotencyKey,
        public ?string $handlerKey = null,
    ) {}
}
